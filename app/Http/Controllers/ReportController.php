<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Support\Quantity;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function receipt(Sale $sale, string $mode)
    {
        $sale->load('items', 'cashier:id,name');

        $pdf = Pdf::loadView('reports.receipt', [
            'sale' => $sale,
            'logo' => $this->logoData(),
            'gcash' => [
                'name' => config('pos.gcash.name'),
                'number' => config('pos.gcash.number'),
            ],
        ])->setPaper('a4', 'portrait');

        return $this->output($pdf, $mode, 'receipt-'.$sale->invoice_number);
    }

    public function daily(Request $request, string $mode)
    {
        $date = (string) $request->query('date', today()->toDateString());
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = today()->toDateString();
        }

        $sales = Sale::whereDate('created_at', $date)
            ->with('cashier:id,name')
            ->withSum('items as units_sold', 'quantity')
            ->latest()
            ->get();

        $summary = [
            'transactions' => $sales->count(),
            'revenue' => $sales->sum('total'),
            'discounts' => $sales->sum('discount'),
            'units' => $sales->sum('units_sold'),
            'methods' => $sales->groupBy('payment_method')->map(fn ($group) => [
                'count' => $group->count(),
                'total' => $group->sum('total'),
            ]),
        ];

        $pdf = Pdf::loadView('reports.daily', [
            'logo' => $this->logoData(),
            'sales' => $sales,
            'summary' => $summary,
            'date' => $date,
        ])->setPaper('a4', 'portrait');

        return $this->output($pdf, $mode, 'pos-daily-'.$date);
    }

    public function dailySales(Request $request, string $mode)
    {
        $from = $request->query('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->query('to') ?: now()->toDateString();

        $rows = \App\Models\RegisterSession::query()
            ->where('status', 'closed')
            ->when($from, fn ($query) => $query->whereDate('closed_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('closed_at', '<=', $to));

        $driver = $rows->getConnection()->getDriverName();
        $dateExpression = match ($driver) {
            'pgsql' => 'CAST(closed_at AS DATE)',
            'sqlite' => "strftime('%Y-%m-%d', closed_at)",
            default => 'DATE(closed_at)',
        };

        $rows = $rows
            ->selectRaw("{$dateExpression} as sale_date, SUM(counted_cash) as cash_total, SUM(total_sales) as sales_total")
            ->groupByRaw($dateExpression)
            ->orderByRaw("{$dateExpression} DESC")
            ->get();

        $pdf = Pdf::loadView('reports.daily-sales', [
            'logo' => $this->logoData(),
            'rows' => $rows,
            'filters' => ['from' => $from, 'to' => $to],
            'total' => $rows->sum('cash_total'),
        ])->setPaper('a4', 'portrait');

        return $this->output($pdf, $mode, 'sales-daily');
    }

    public function stock(Request $request, string $mode)
    {
        $search = trim((string) $request->query('q', ''));

        $products = Product::query()
            ->when($search !== '', fn ($query) => $query->search($search))
            ->orderBy('id')
            ->get();

        $summary = [
            'products' => Product::count(),
            'units' => Quantity::round(Product::sum('stock')),
            'low_stock' => Product::active()->lowStock()->count(),
            'out_of_stock' => Product::where('stock', 0)->count(),
            'value' => Product::active()->get()->sum('stock_value'),
        ];

        $pdf = Pdf::loadView('reports.stock', [
            'logo' => $this->logoData(),
            'products' => $products,
            'summary' => $summary,
            'search' => $search,
        ])->setPaper('a4', 'landscape');

        return $this->output($pdf, $mode, 'inventory-stock');
    }

    public function transactions(Request $request, string $mode)
    {
        $sales = $this->filteredSales($request)
            ->with('cashier:id,name')
            ->withSum('items as units_sold', 'quantity')
            ->latest()
            ->get();

        $summary = [
            'transactions' => $sales->count(),
            'revenue' => $sales->sum('total'),
            'discounts' => $sales->sum('discount'),
            'units' => $sales->sum('units_sold'),
            'today' => Sale::whereDate('created_at', today())->sum('total'),
        ];

        $pdf = Pdf::loadView('reports.transactions', [
            'logo' => $this->logoData(),
            'sales' => $sales,
            'summary' => $summary,
            'filters' => [
                'q' => $request->query('q', ''),
                'from' => $request->query('from', ''),
                'to' => $request->query('to', ''),
            ],
        ])->setPaper('a4', 'landscape');

        return $this->output($pdf, $mode, 'sales-transactions');
    }

    private function filteredSales(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $from = $request->query('from');
        $to = $request->query('to');
        $like = '%'.mb_strtolower($search).'%';

        return Sale::query()
            ->when($search !== '', function ($query) use ($like) {
                $query->where(function ($query) use ($like) {
                    $query->whereRaw('LOWER(invoice_number) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(customer_name) LIKE ?', [$like]);
                });
            })
            ->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to));
    }

    private function logoData(): string
    {
        $path = public_path('img/hifive.png');

        return is_file($path) ? base64_encode((string) file_get_contents($path)) : '';
    }

    private function output($pdf, string $mode, string $filename)
    {
        if ($mode === 'download') {
            return $pdf->download($filename.'.pdf');
        }

        if ($mode === 'print') {
            return view('reports.print', [
                'title' => $filename,
                'pdf' => base64_encode($pdf->output()),
            ]);
        }

        return $pdf->stream($filename.'.pdf', ['Attachment' => false]);
    }
}
