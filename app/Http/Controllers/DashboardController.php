<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Support\ChartData;
use App\Support\Quantity;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $todaySales = Sale::whereDate('created_at', today());
        $myTodaySales = Sale::where('user_id', $user->id)->whereDate('created_at', today());
        $stats = [
            'products' => Product::count(),
            'low_stock' => Product::active()->lowStock()->count(),
            'inventory_value' => Product::active()->get()->sum('stock_value'),
            'sales_today' => (clone $todaySales)->count(),
            'revenue_today' => Quantity::round((clone $todaySales)->sum('total') - (clone $todaySales)->sum('refunded_total')),
            'customers_today' => (clone $todaySales)->distinct('customer_name')->count('customer_name'),
            'sales_all' => Sale::count(),
            'revenue_all' => Quantity::round(Sale::sum('total') - Sale::sum('refunded_total')),
            'discounts_all' => Sale::sum('discount'),
            'out_of_stock' => Product::where('stock', 0)->count(),
            'my_sales_today' => (clone $myTodaySales)->count(),
            'my_revenue_today' => Quantity::round((clone $myTodaySales)->sum('total') - (clone $myTodaySales)->sum('refunded_total')),
        ];

        $recentSales = Sale::with('items')->latest()->take(6)->get();
        $lowStockProducts = Product::active()->lowStock()->orderBy('id')->take(6)->get();

        $salesTrend = ChartData::salesByDay(Sale::query());
        $stockByCategory = ChartData::stockByUnit();
        $lowStockByCategory = ChartData::lowStockByUnit();
        $hourlySales = ChartData::salesByHour(Sale::query());

        $chartSales = [
            'labels' => array_column($salesTrend, 'label'),
            'values' => array_column($salesTrend, 'value'),
        ];
        $chartCategories = [
            'labels' => array_column($stockByCategory, 'label'),
            'values' => array_column($stockByCategory, 'value'),
        ];
        $chartLowStock = [
            'labels' => array_column($lowStockByCategory, 'label'),
            'values' => array_column($lowStockByCategory, 'value'),
        ];
        $chartHourlySales = [
            'labels' => array_column($hourlySales, 'label'),
            'values' => array_column($hourlySales, 'value'),
        ];

        return view('dashboard.index', compact(
            'user',
            'stats',
            'recentSales',
            'lowStockProducts',
            'chartSales',
            'chartCategories',
            'chartLowStock',
            'chartHourlySales'
        ));
    }
}