@extends('layouts.app')

@section('title', 'Sales')
@section('heading', 'Sales')
@section('subheading', 'Sales summary and transaction history')

@section('content')
    <div class="page-tabs" role="tablist" aria-label="Sales views">
        <button type="button" class="page-tab is-active" data-sales-tab="transactions" aria-selected="true">Transactions</button>
        <button type="button" class="page-tab" data-sales-tab="daily" aria-selected="false">Daily Sales</button>
    </div>

    <div class="tab-panel" data-sales-panel="transactions">
    <div class="grid grid-4 mb-4">
        <div class="card stat-card">
            <div><div class="stat-label">Transactions</div><div class="stat-value">{{ $summary['transactions'] }}</div></div>
            <div class="stat-icon blue"><x-icon name="receipt" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Revenue</div><div class="stat-value">₱{{ number_format((float) $summary['revenue'], 2) }}</div><div class="stat-note">For current filters</div></div>
            <div class="stat-icon green"><x-icon name="peso" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Units sold</div><div class="stat-value">{{ $summary['units'] }}</div></div>
            <div class="stat-icon"><x-icon name="package" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Today's revenue</div><div class="stat-value">₱{{ number_format((float) $summary['today'], 2) }}</div></div>
            <div class="stat-icon blue"><x-icon name="trend-up" size="20" /></div>
        </div>
    </div>

    <div class="chart-grid mb-4">
        <x-chart title="Revenue Trend" prefix="₱" :labels="$chartSales['labels']" :values="$chartSales['values']" color="#7c3aed" />
        <x-chart title="Revenue by Payment Method" prefix="₱" :labels="$chartMethods['labels']" :values="$chartMethods['values']" color="#7c3aed" />
    </div>

    <div class="card mb-4">
        <div class="card-header">
            <div><h2>Transactions</h2><p>Click View details to see the itemized receipt</p></div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <span class="badge badge-info">{{ $sales->total() }} total records</span>
                <a class="btn btn-view btn-sm" target="_blank" rel="noopener" href="{{ route('sales.report.transactions', ['mode' => 'stream'] + $reportFilters) }}"><x-icon name="receipt" /> View PDF</a>
                <a class="btn btn-download btn-sm" href="{{ route('sales.report.transactions', ['mode' => 'download'] + $reportFilters) }}"><x-icon name="download" /> Download PDF</a>
                <a class="btn btn-print btn-sm" target="_blank" rel="noopener" href="{{ route('sales.report.transactions', ['mode' => 'print'] + $reportFilters) }}"><x-icon name="print" /> Print</a>
            </div>
        </div>
        <div class="card-body" style="padding-bottom:12px;">
            <form method="GET" action="{{ route('sales.index') }}" class="filter-bar" data-live-search>
                <div class="form-group" style="flex:1;">
                    <label for="q">Search sales</label>
                    <x-odoo-search id="q" name="q" :value="request()->query('q', '')" placeholder="Invoice or customer" :submit-on-clear="true" />
                </div>
                <div class="form-group">
                    <label for="from">From</label>
                    <input id="from" name="from" class="input" type="date" value="{{ request()->query('from', '') }}">
                </div>
                <div class="form-group">
                    <label for="to">To</label>
                    <input id="to" name="to" class="input" type="date" value="{{ request()->query('to', '') }}">
                </div>
                <div class="form-group filter-actions">
                    <button type="submit" class="btn btn-dark"><x-icon name="search" /> Filter</button>
                    <a href="{{ route('sales.index') }}" class="btn btn-outline"><x-icon name="reset" /> Reset</a>
                </div>
            </form>
        </div>
        <div class="table-wrap">
            <table id="transactionsTable">
                <thead>
                    <tr><th>Invoice</th><th>Date</th><th>Customer</th><th>Cashier</th><th class="center">Units</th><th>Payment</th><th class="right">Subtotal</th><th class="right">Discount</th><th class="right">Total</th><th class="right">Action</th></tr>
                </thead>
                <tbody>
                    @forelse ($sales as $sale)
                        <tr>
                            <td><strong>{{ $sale->invoice_number }}</strong></td>
                            <td>{{ $sale->created_at->format('M d, Y') }}<br><span style="font-size:11px;color:#6b7280;">{{ $sale->created_at->format('h:i A') }}</span></td>
                            <td>{{ $sale->customer_name }}</td>
                            <td>{{ $sale->cashier->name ?? '-' }}</td>
                            <td class="center">{{ $sale->units_sold }}</td>
                            <td><span class="badge badge-muted">{{ ucfirst($sale->payment_method) }}</span></td>
                            <td class="right">₱{{ number_format((float) $sale->subtotal, 2) }}</td>
                            <td class="right">₱{{ number_format((float) $sale->discount, 2) }}</td>
                            <td class="right"><strong>₱{{ number_format((float) $sale->total, 2) }}</strong></td>
                            <td style="text-align:right;">
                                <div style="display:flex;gap:4px;justify-content:flex-end;flex-wrap:wrap;">
                                    <button type="button" class="btn btn-outline btn-sm" data-sale="{{ $sale->id }}"><x-icon name="eye" /> View details</button>
                                    <a class="btn btn-view btn-sm" target="_blank" rel="noopener" title="View receipt PDF" href="{{ route('sales.report.receipt', ['sale' => $sale->id, 'mode' => 'stream']) }}"><x-icon name="eye" /> PDF</a>
                                    <a class="btn btn-print btn-sm" target="_blank" rel="noopener" title="Print receipt PDF" href="{{ route('sales.report.receipt', ['sale' => $sale->id, 'mode' => 'print']) }}"><x-icon name="print" /> Print</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="empty-state">No sales match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($sales->hasPages())
            <div style="padding:16px 20px;">{{ $sales->render() }}</div>
        @endif
    </div>

    <div class="card mb-4">
        <div class="card-header">
            <div><h2>Payment methods</h2><p>Revenue split for the current filters</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Method</th><th class="center">Transactions</th><th class="right">Total</th></tr></thead>
                <tbody>
                    @forelse ($summary['methods'] as $method => $data)
                        <tr>
                            <td><span class="badge badge-muted">{{ ucfirst($method) }}</span></td>
                            <td class="center">{{ $data['count'] }}</td>
                            <td class="right"><strong>₱{{ number_format((float) $data['total'], 2) }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="empty-state">No payments match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    </div>

    <div class="tab-panel" data-sales-panel="daily" hidden>
        <div class="card mb-4">
            <div class="card-header">
                <div><h2>Daily sales</h2><p>Counted cash from closed register sessions per day</p></div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <a class="btn btn-view btn-sm" target="_blank" rel="noopener" href="{{ route('sales.report.daily', ['mode' => 'stream'] + $dailyReportFilters) }}"><x-icon name="receipt" /> View PDF</a>
                    <a class="btn btn-download btn-sm" href="{{ route('sales.report.daily', ['mode' => 'download'] + $dailyReportFilters) }}"><x-icon name="download" /> Download PDF</a>
                    <a class="btn btn-print btn-sm" target="_blank" rel="noopener" href="{{ route('sales.report.daily', ['mode' => 'print'] + $dailyReportFilters) }}"><x-icon name="print" /> Print</a>
                </div>
            </div>
            <div class="card-body" style="padding-bottom:12px;">
                <form method="GET" action="{{ route('sales.index') }}" class="filter-bar">
                    <input type="hidden" name="tab" value="daily">
                    <div class="form-group">
                        <label for="daily_from">From</label>
                        <input id="daily_from" name="from" class="input" type="date" value="{{ $dailyReportFilters['from'] ?? '' }}">
                    </div>
                    <div class="form-group">
                        <label for="daily_to">To</label>
                        <input id="daily_to" name="to" class="input" type="date" value="{{ $dailyReportFilters['to'] ?? '' }}">
                    </div>
                    <div class="form-group filter-actions">
                        <button type="submit" class="btn btn-dark"><x-icon name="search" /> Filter</button>
                        <a href="{{ route('sales.index', ['tab' => 'daily']) }}" class="btn btn-outline"><x-icon name="reset" /> Reset</a>
                    </div>
                </form>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Date</th><th class="right">Counted Cash</th><th class="right">Sales</th></tr></thead>
                    <tbody>
                        @forelse ($dailySales as $row)
                            <tr>
                                <td>{{ \Illuminate\Support\Carbon::parse($row->sale_date)->format('M d, Y') }}</td>
                                <td class="right"><strong>₱{{ number_format((float) $row->cash_total, 2) }}</strong></td>
                                <td class="right">₱{{ number_format((float) ($row->sales_total ?? 0), 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="empty-state">No closed register sessions for this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
                <div style="padding:14px 20px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;border-top:1px solid var(--border);">
                <span style="font-size:12px;color:#6b7280;font-weight:700;">Total counted cash</span>
                <strong>₱{{ number_format((float) $dailyTotal, 2) }}</strong>
            </div>
            @if ($dailySales->hasPages())
                <div style="padding:0 20px 16px;">{{ $dailySales->links() }}</div>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
<script>
    const saleDetailUrl = '{{ route('sales.show', ['sale' => '__ID__']) }}';
    const salesReceiptUrl = (id) => '{{ route('sales.report.receipt', ['sale' => '__ID__', 'mode' => 'stream']) }}'.replace('__ID__', id);
    const transactionsBody = document.querySelector('#transactionsTable tbody');

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[character]));

    transactionsBody?.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-sale]');
        if (!button) return;

        const response = await fetch(saleDetailUrl.replace('__ID__', button.dataset.sale), {
            headers: { 'Accept': 'application/json' },
        });

        if (!response.ok) {
            Swal.fire({ icon: 'error', title: 'Could not load sale details' });
            return;
        }

        const { sale } = await response.json();
        const rows = sale.items.map((item) => `
            <tr>
                <td>${escapeHtml(item.name)}</td>
                <td style="text-align:center;">${item.quantity}</td>
                <td style="text-align:right;">${'₱' + Number(item.unit_price).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}</td>
                <td style="text-align:right;">${'₱' + Number(item.subtotal).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}</td>
            </tr>`).join('');

        Swal.fire({
            title: sale.invoice_number,
            html: `
                <p style="margin:0 0 10px;text-align:left;font-size:12px;color:#6b7280;">
                    ${escapeHtml(sale.created_at)}<br>
                    Customer: ${escapeHtml(sale.customer_name || 'Walk-in Customer')}<br>
                    Cashier: ${escapeHtml(sale.cashier)} &bull; ${escapeHtml(sale.payment_method)}${sale.note ? `<br>Note: ${escapeHtml(sale.note)}` : ''}
                </p>
                <table class="receipt-table">
                    <thead><tr><th style="text-align:left;">Item</th><th style="text-align:center;">Qty</th><th style="text-align:right;">Price</th><th style="text-align:right;">Amount</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
                <div style="text-align:left;margin-top:10px;font-size:13px;">
                    <div style="display:flex;justify-content:space-between;"><span>Subtotal</span><span>${'₱' + Number(sale.subtotal).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}</span></div>
                    <div style="display:flex;justify-content:space-between;"><span>Discount</span><span>${'₱' + Number(sale.discount).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}</span></div>
                    <div style="display:flex;justify-content:space-between;font-weight:800;"><span>Total</span><span>${'₱' + Number(sale.total).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}</span></div>
                    <div style="display:flex;justify-content:space-between;color:#6b7280;"><span>Cash</span><span>${'₱' + Number(sale.cash_amount).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}</span></div>
                    <div style="display:flex;justify-content:space-between;color:#6b7280;"><span>Change</span><span>${'₱' + Number(sale.change_amount).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}</span></div>
                </div>`,
            width: 620,
            showCancelButton: true,
            confirmButtonText: 'View receipt',
            cancelButtonText: 'Close',
            reverseButtons: true,
        }).then((result) => {
            if (result.isConfirmed) window.open(salesReceiptUrl(sale.id || button.dataset.sale), '_blank', 'noopener');
        });
    });

    const salesTabs = document.querySelectorAll('[data-sales-tab]');
    const salesPanels = document.querySelectorAll('[data-sales-panel]');

    function activateSalesTab(name) {
        salesTabs.forEach((tab) => {
            const active = tab.dataset.salesTab === name;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        salesPanels.forEach((panel) => {
            panel.hidden = panel.dataset.salesPanel !== name;
        });
    }

    salesTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const name = tab.dataset.salesTab;
            activateSalesTab(name);
            const url = new URL(window.location.href);
            url.searchParams.set('tab', name);
            history.replaceState({}, '', url.toString());
        });
    });

    const requestedSalesTab = new URLSearchParams(window.location.search).get('tab');
    activateSalesTab(requestedSalesTab === 'daily' ? 'daily' : 'transactions');
</script>
@endpush
