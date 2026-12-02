@extends('layouts.app')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')
@section('subheading', 'Overview of your HIFIVE Hardware & Construction Supplies workspace')

@section('content')
    @if ($user->isAdmin())
        <div class="grid grid-4 mb-4">
            <div class="card stat-card">
                <div><div class="stat-label">Products</div><div class="stat-value">{{ $stats['products'] }}</div><div class="stat-note">Items in inventory</div></div>
                <div class="stat-icon blue"><x-icon name="box" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Low stock</div><div class="stat-value">{{ $stats['low_stock'] }}</div><div class="stat-note">Needs restocking</div></div>
                <div class="stat-icon red"><x-icon name="alert" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Sales today</div><div class="stat-value">{{ $stats['sales_today'] }}</div><div class="stat-note">Transactions recorded</div></div>
                <div class="stat-icon green"><x-icon name="receipt" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Revenue today</div><div class="stat-value">₱{{ number_format((float) $stats['revenue_today'], 2) }}</div><div class="stat-note">Total for today</div></div>
                <div class="stat-icon"><x-icon name="peso" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Customers today</div><div class="stat-value">{{ $stats['customers_today'] }}</div><div class="stat-note">Unique POS customers</div></div>
                <div class="stat-icon blue"><x-icon name="user" size="20" /></div>
            </div>
        </div>

        <div class="grid grid-3 mb-4">
            <div class="card stat-card">
                <div><div class="stat-label">Total transactions</div><div class="stat-value">{{ $stats['sales_all'] }}</div></div>
                <div class="stat-icon blue"><x-icon name="receipt" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">All-time revenue</div><div class="stat-value">₱{{ number_format((float) $stats['revenue_all'], 2) }}</div></div>
                <div class="stat-icon green"><x-icon name="peso" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Inventory value</div><div class="stat-value">₱{{ number_format((float) $stats['inventory_value'], 2) }}</div></div>
                <div class="stat-icon blue"><x-icon name="layers" size="20" /></div>
            </div>
        </div>

        <div class="grid grid-2">
            <div class="card">
                <div class="card-header">
                    <div><h2>Recent sales</h2><p>Latest transactions across all users</p></div>
                    <a href="{{ route('sales.index') }}" class="btn btn-outline btn-sm"><x-icon name="chart" /> View report</a>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Invoice</th><th>Customer</th><th>Cashier</th><th>Total</th></tr></thead>
                        <tbody>
                            @forelse ($recentSales as $sale)
                                <tr>
                                    <td><strong>{{ $sale->invoice_number }}</strong><br><span style="font-size:11px;color:#6b7280;">{{ $sale->created_at->format('M d, h:i A') }}</span></td>
                                    <td>{{ $sale->customer_name }}</td>
                                    <td>{{ $sale->cashier->name ?? '-' }}</td>
                                    <td><strong>₱{{ number_format((float) $sale->total, 2) }}</strong></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="empty-state">No sales recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div><h2>Low stock alerts</h2><p>Items at or below reorder level</p></div>
                    <a href="{{ route('inventory.index') }}" class="btn btn-outline btn-sm"><x-icon name="box" /> Manage stock</a>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Item</th><th>Internal Reference</th><th>Unit Type</th><th>Stock</th></tr></thead>
                        <tbody>
                            @forelse ($lowStockProducts as $product)
                                <tr>
                                    <td><strong>{{ $product->name }}</strong></td>
                                    <td>{{ $product->internal_reference }}</td>
                                    <td>{{ $product->unit_type }}</td>
                                    <td><span class="badge badge-warning">{{ $product->stock }} left</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="empty-state">All items have enough stock.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @elseif ($user->role === 'pos')
        <div class="grid grid-3 mb-4">
            <div class="card stat-card">
                <div><div class="stat-label">My sales today</div><div class="stat-value">{{ $stats['my_sales_today'] }}</div><div class="stat-note">Transactions you handled</div></div>
                <div class="stat-icon green"><x-icon name="receipt" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">My revenue today</div><div class="stat-value">₱{{ number_format((float) $stats['my_revenue_today'], 2) }}</div></div>
                <div class="stat-icon"><x-icon name="peso" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Store sales today</div><div class="stat-value">{{ $stats['sales_today'] }}</div></div>
                <div class="stat-icon blue"><x-icon name="chart" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Customers today</div><div class="stat-value">{{ $stats['customers_today'] }}</div></div>
                <div class="stat-icon blue"><x-icon name="user" size="20" /></div>
            </div>
        </div>
        <div class="card">
            <div class="card-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
                <div>
                    <h2 style="margin:0 0 4px;font-size:16px;">Ready to sell?</h2>
                    <p style="margin:0;color:#6b7280;font-size:13px;">Open the POS to pick items from the live inventory and record a sale.</p>
                </div>
                <a href="{{ route('pos.index') }}" class="btn btn-primary"><x-icon name="cart" /> Open POS</a>
            </div>
        </div>
    @elseif ($user->role === 'inventory')
        <div class="grid grid-4 mb-4">
            <div class="card stat-card">
                <div><div class="stat-label">Products</div><div class="stat-value">{{ $stats['products'] }}</div></div>
                <div class="stat-icon blue"><x-icon name="box" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Low stock</div><div class="stat-value">{{ $stats['low_stock'] }}</div></div>
                <div class="stat-icon"><x-icon name="alert" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Out of stock</div><div class="stat-value">{{ $stats['out_of_stock'] }}</div></div>
                <div class="stat-icon red"><x-icon name="trash" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Inventory value</div><div class="stat-value">₱{{ number_format((float) $stats['inventory_value'], 2) }}</div></div>
                <div class="stat-icon green"><x-icon name="peso" size="20" /></div>
            </div>
        </div>
        <div class="card">
            <div class="card-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
                <div>
                    <h2 style="margin:0 0 4px;font-size:16px;">Inventory control</h2>
                    <p style="margin:0;color:#6b7280;font-size:13px;">Add products, update prices and restock items used by the POS.</p>
                </div>
                <a href="{{ route('inventory.index') }}" class="btn btn-primary"><x-icon name="layers" /> Manage inventory</a>
            </div>
        </div>
    @else
        <div class="grid grid-4 mb-4">
            <div class="card stat-card">
                <div><div class="stat-label">Transactions</div><div class="stat-value">{{ $stats['sales_all'] }}</div></div>
                <div class="stat-icon blue"><x-icon name="receipt" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Revenue today</div><div class="stat-value">₱{{ number_format((float) $stats['revenue_today'], 2) }}</div></div>
                <div class="stat-icon green"><x-icon name="peso" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">All-time revenue</div><div class="stat-value">₱{{ number_format((float) $stats['revenue_all'], 2) }}</div></div>
                <div class="stat-icon"><x-icon name="trend-up" size="20" /></div>
            </div>
            <div class="card stat-card">
                <div><div class="stat-label">Discounts given</div><div class="stat-value">₱{{ number_format((float) $stats['discounts_all'], 2) }}</div></div>
                <div class="stat-icon red"><x-icon name="tag" size="20" /></div>
            </div>
        </div>
        <div class="card">
            <div class="card-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
                <div>
                    <h2 style="margin:0 0 4px;font-size:16px;">Sales performance</h2>
                    <p style="margin:0;color:#6b7280;font-size:13px;">Review transactions and filter reports by date or customer.</p>
                </div>
                <a href="{{ route('sales.index') }}" class="btn btn-primary"><x-icon name="chart" /> Open sales report</a>
            </div>
        </div>
    @endif

    <div class="chart-grid mb-4">
        <x-chart title="Sales - Last 30 Days" prefix="₱" :labels="$chartSales['labels']" :values="$chartSales['values']" color="#7c3aed" />
        <x-chart title="On Hand by Unit" :labels="$chartCategories['labels']" :values="$chartCategories['values']" color="#2563eb" />
        <x-chart title="Low Stock by Unit" :labels="$chartLowStock['labels']" :values="$chartLowStock['values']" color="#dc2626" />
        <x-chart title="Today's Sales by Hour" prefix="₱" :labels="$chartHourlySales['labels']" :values="$chartHourlySales['values']" color="#f59e0b" />
    </div>
@endsection

