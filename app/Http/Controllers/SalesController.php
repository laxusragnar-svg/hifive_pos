<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Support\ChartData;
use App\Support\Quantity;
use Illuminate\Http\Request;

class SalesController extends Controller
{
    public function index(Request $request)
    {
        return view('sales.index', $this->reportData($request) + ['request' => $request]);
    }

    /**
     * Build the sales summary, charts and paginated transactions.
     *
     * @return array<string, mixed>
     */
    private function reportData(Request $request): array
    {
        $sales = $this->filtered($request)
            ->with('cashier:id,name')
            ->withSum('items as units_sold', 'quantity')
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $matching = $this->filtered($request)->withSum('items as units_sold', 'quantity')->get();
        $summary = [
            'transactions' => $matching->count(),
            'revenue' => $matching->sum('total'),
            'discounts' => $matching->sum('discount'),
            'units' => Quantity::round($matching->sum('units_sold')),
            'today' => Sale::whereDate('created_at', today())->sum('total'),
            'methods' => $matching->groupBy('payment_method')->map(fn ($group) => [
                'count' => $group->count(),
                'total' => $group->sum('total'),
            ]),
        ];

        $salesTrend = ChartData::salesByDay($this->filtered($request));
        $chartSales = [
            'labels' => array_column($salesTrend, 'label'),
            'values' => array_column($salesTrend, 'value'),
        ];
        $chartMethods = [
            'labels' => $summary['methods']->keys()->all(),
            'values' => $summary['methods']->map(fn ($method) => $method['total'])->all(),
        ];
        $reportFilters = array_filter([
            'q' => (string) $request->query('q', ''),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ], fn ($value) => $value !== '');

        return compact('sales', 'summary', 'chartSales', 'chartMethods', 'reportFilters');
    }

    public function show(Sale $sale)
    {
        $sale->load('items', 'cashier:id,name');

        return response()->json([
            'sale' => [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'created_at' => $sale->created_at->format('M d, Y h:i A'),
                'customer_name' => $sale->customer_name,
                'cashier' => $sale->cashier->name ?? '-',
                'payment_method' => $sale->payment_method,
                'subtotal' => $sale->subtotal,
                'discount' => $sale->discount,
                'total' => $sale->total,
                'cash_amount' => $sale->cash_amount,
                'change_amount' => $sale->change_amount,
                'items' => $sale->items->map(fn ($item) => [
                    'name' => $item->product_name,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'subtotal' => $item->subtotal,
                ]),
            ],
        ]);
    }

    private function filtered(Request $request)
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
}
