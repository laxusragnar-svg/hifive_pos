@include('reports.styles')
<body>
    <div class="report-head">
        <div class="brand">
            @if ($logo)<img src="data:image/png;base64,{{ $logo }}" alt="HIFIVE Hardware & Construction Supplies">@endif
            <span class="report-brand-name"><span class="report-brand-name-main">HIFIVE HARDWARE</span><span class="report-brand-name-sub">&amp; CONSTRUCTION SUPPLIES</span></span>
        </div>
        <div class="report-title">Official Receipt</div>
        <div class="meta">
            Invoice: <span class="strong">{{ $sale->invoice_number }}</span><br>
            Date: {{ $sale->created_at->format('M d, Y h:i A') }}
        </div>
    </div>

    <table class="totals">
        <tr><td class="label-cell">Customer</td><td>{{ $sale->customer_name ?: 'Walk-in Customer' }}</td></tr>
        <tr><td class="label-cell">Cashier</td><td>{{ $sale->cashier->name ?? '-' }}</td></tr>
        <tr><td class="label-cell">Payment method</td><td>{{ ucfirst($sale->payment_method) }}</td></tr>
        @if ($sale->note)
            <tr><td class="label-cell">Note</td><td>{{ $sale->note }}</td></tr>
        @endif
    </table>

    <div class="section-title">Items</div>
    @if ($sale->items->isEmpty())
        <div class="empty">No items recorded for this sale.</div>
    @else
        <table class="data">
            <thead>
                <tr>
                    <th>Item</th>
                    <th class="center">Qty</th>
                    <th class="right">Unit price</th>
                    <th class="right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sale->items as $item)
                    <tr>
                        <td>
                            <span class="strong">{{ $item->product_name }}</span>
                        </td>
                        <td class="center">{{ $item->quantity }}</td>
                        <td class="right">₱{{ number_format((float) $item->unit_price, 2) }}</td>
                        <td class="right">₱{{ number_format((float) $item->subtotal, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table class="totals">
        <tr><td class="label-cell">Subtotal</td><td class="right">₱{{ number_format((float) $sale->subtotal, 2) }}</td></tr>
        <tr><td class="label-cell">Discount</td><td class="right">₱{{ number_format((float) $sale->discount, 2) }}</td></tr>
        <tr class="grand"><td>Total</td><td class="right">₱{{ number_format((float) $sale->total, 2) }}</td></tr>
        <tr><td class="label-cell">Cash received</td><td class="right">₱{{ number_format((float) $sale->cash_amount, 2) }}</td></tr>
        <tr><td class="label-cell">Change</td><td class="right">₱{{ number_format((float) $sale->change_amount, 2) }}</td></tr>
    </table>

    @if ($sale->payment_method === 'gcash')
        <div class="section-title">GCash payment</div>
        <table class="totals">
            <tr><td class="label-cell">Account name</td><td>{{ $gcash['name'] ?: '-' }}</td></tr>
            <tr><td class="label-cell">Account number</td><td>{{ $gcash['number'] ?: '-' }}</td></tr>
        </table>
    @endif

    <div class="footer center">Thank you for shopping with HIFIVE HARDWARE & CONSTRUCTION SUPPLIES. This receipt is valid for returns within 7 days.</div>
</body>

