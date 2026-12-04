<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Support\ChartData;
use App\Support\Quantity;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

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
        $transactionQuery = $request->query();
        unset($transactionQuery['daily_page']);
        $transactionQuery['tab'] = 'transactions';

        $sales = $this->filtered($request)
            ->with('cashier:id,name')
            ->withSum('items as units_sold', 'quantity')
            ->latest()
            ->paginate(10)
            ->appends($transactionQuery);

        $matching = $this->filtered($request)->withSum('items as units_sold', 'quantity')->get();
        $summary = [
            'transactions' => $matching->count(),
            'revenue' => Quantity::round($matching->sum('total') - $matching->sum('refunded_total')),
            'discounts' => $matching->sum('discount'),
            'units' => Quantity::round($matching->sum('units_sold')),
            'today' => Quantity::round(Sale::whereDate('created_at', today())->sum('total') - Sale::whereDate('created_at', today())->sum('refunded_total')),
            'methods' => $matching->groupBy('payment_method')->map(fn ($group) => [
                'count' => $group->count(),
                'total' => Quantity::round($group->sum('total') - $group->sum('refunded_total')),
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

        $dailyRows = $this->dailySalesQuery($request)->get();
        $dailyPerPage = 15;
        $dailyPage = max(1, Paginator::resolveCurrentPage('daily_page'));
        $dailyQuery = $request->query();
        unset($dailyQuery['page'], $dailyQuery['daily_page']);
        $dailyQuery['tab'] = 'daily';

        $dailySales = new LengthAwarePaginator(
            $dailyRows->forPage($dailyPage, $dailyPerPage)->values(),
            $dailyRows->count(),
            $dailyPerPage,
            $dailyPage,
            [
                'path' => route('sales.index'),
                'pageName' => 'daily_page',
                'query' => $dailyQuery,
            ]
        );

        $dailyTotal = Quantity::round($dailyRows->sum('cash_total'));
        $dailyReportFilters = [
            'from' => (string) ($request->query('from') ?: now()->startOfMonth()->toDateString()),
            'to' => (string) ($request->query('to') ?: now()->toDateString()),
        ];

        return compact('sales', 'summary', 'chartSales', 'chartMethods', 'reportFilters', 'dailySales', 'dailyTotal', 'dailyReportFilters');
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
                'note' => $sale->note,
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

    private function dailySalesQuery(Request $request)
    {
        $from = $request->query('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->query('to') ?: now()->toDateString();

        $query = \App\Models\RegisterSession::query()
            ->where('status', 'closed')
            ->when($from, fn ($query) => $query->whereDate('closed_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('closed_at', '<=', $to));

        $driver = $query->getConnection()->getDriverName();
        $dateExpression = match ($driver) {
            'pgsql' => 'CAST(closed_at AS DATE)',
            'sqlite' => "strftime('%Y-%m-%d', closed_at)",
            default => 'DATE(closed_at)',
        };

        return $query
            ->selectRaw("{$dateExpression} as sale_date, SUM(counted_cash) as cash_total, SUM(total_sales) as sales_total")
            ->groupByRaw($dateExpression)
            ->orderByRaw("{$dateExpression} DESC");
    }
}