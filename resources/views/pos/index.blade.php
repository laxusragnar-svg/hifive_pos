@extends('layouts.app')

@section('title', 'Point of Sale')
@section('heading', 'Point of Sale')
@section('subheading', 'Select items from live inventory and complete a sale')

@section('actions')
    <button type="button" class="btn btn-outline btn-sm" id="posInstallAppBtn"><x-icon name="download" /> Install app</button>
    <button type="button" class="btn btn-danger btn-sm" id="closeRegisterBtn" style="display:none;"><x-icon name="close" /> Close Register</button>
    <button type="button" class="btn btn-gcash btn-sm" data-fullscreen-toggle>
        <x-icon name="expand" class="enter-icon" />
        <x-icon name="compress" class="exit-icon" style="display:none;" />
        <span data-fullscreen-label>Full screen</span>
    </button>
@endsection

@section('content')
    @php
        $toPayload = fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'internal_reference' => $p->internal_reference,
            'unit_type' => $p->unit_type,
            'price' => (float) $p->price,
            'cost' => (float) $p->cost,
            'stock' => $p->stock,
        ];
        $productData = $products->getCollection()->map($toPayload)->values();
        $allProductData = $allProducts->map($toPayload)->values();
    @endphp

    <div class="pos-register-card" id="posRegisterCard">
        <div class="card pos-register-home-card">
            <div class="card-header pos-register-home-header">
                <div>
                    <h2>HiFive</h2>
                </div>
                <div class="pos-card-menu">
                    <button type="button" class="btn btn-outline btn-sm pos-card-menu-btn" id="posCardMenuBtn" aria-label="Register menu" aria-haspopup="true" aria-expanded="false">⋮</button>
                    <div class="pos-card-menu-dropdown" id="posCardMenuDropdown" hidden>
                        <a href="{{ route('orders.index') }}" class="pos-card-menu-item">Sessions / Register History</a>
                        <a href="{{ route('orders.index') }}" class="pos-card-menu-item">Orders</a>
                    </div>
                </div>
            </div>
            <div class="card-body pos-register-home-body">
                <div class="pos-register-home-action">
                    <button type="button" class="btn btn-primary" id="posRegisterActionButton">{{ $posRegister['open'] ? 'Continue Selling' : 'Open Register' }}</button>
                </div>
                <div class="pos-register-charts">
                    <div class="chart-card pos-register-chart-card">
                        <div class="chart-card-head">
                            <span>Register summary</span>
                            <span class="chart-total">{{ $posRegister['date'] }}</span>
                        </div>
                        <div class="chart-canvas-wrap pos-register-chart-canvas">
                            <canvas id="posRegisterStatsChart" aria-label="Register session summary" role="img"></canvas>
                        </div>
                    </div>
                    <div class="chart-card pos-register-chart-card">
                        <div class="chart-card-head">
                            <span>Sales - Last 7 Days</span>
                        </div>
                        <div class="chart-canvas-wrap pos-register-chart-canvas">
                            <canvas id="posSalesSparkline" aria-label="Recent daily POS sales" role="img"></canvas>
                        </div>
                    </div>
                    <div class="chart-card pos-register-chart-card">
                        <div class="chart-card-head">
                            <span>Register Cash Balance</span>
                        </div>
                        <div class="chart-canvas-wrap pos-register-chart-canvas">
                            <canvas id="posRegisterSessionsChart" aria-label="Register opening and closing cash balance" role="img"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="pos-layout pos-mobile-view-products" id="posLayout" hidden>
        <div class="pos-mobile-tabs" id="posMobileTabs" role="tablist" aria-label="POS view">
            <button type="button" class="pos-mobile-tab is-active" data-pos-view="products" role="tab" aria-selected="true">Products</button>
            <button type="button" class="pos-mobile-tab" data-pos-view="cart" role="tab" aria-selected="false">Cart <span class="pos-mobile-cart-count" id="posMobileCartCount">0</span></button>
        </div>
        <section class="card pos-products-panel">
            <div class="card-header">
                <div><h2>Products</h2><p>{{ $products->total() }} items available from inventory</p></div>
                <form method="GET" action="{{ route('pos.index') }}" id="posProductForm" style="display:flex;gap:10px;flex-wrap:wrap;">
                    <x-odoo-search id="productSearch" name="product_q" :value="$search" placeholder="Search by name, internal reference or unit" :submit-on-clear="true" />
                </form>
            </div>
            <div class="card-body">
                <div id="productGrid" class="product-table-wrap">
                    <table class="product-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Internal Reference</th>
                                <th class="right">Sales Price</th>
                                <th class="right">Cost</th>
                                <th class="center">On Hand</th>
                                <th>Unit Type</th>
                            </tr>
                        </thead>
                        <tbody id="productRows"></tbody>
                    </table>
                </div>
                @if ($products->hasPages())
                    <div id="posPagination" style="padding-top:14px;">{{ $products->render() }}</div>
                @endif
            </div>
        </section>

        <section class="card cart-panel">
            <div class="card-header">
                <div><h2>Current sale</h2><p><span id="cartCount">0</span> item(s) in cart</p></div>
                <button type="button" id="clearCart" class="btn btn-outline btn-sm"><x-icon name="trash" /> Clear</button>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="customerName">Customer</label>
                    <input id="customerName" class="input" type="text" maxlength="100" placeholder="Walk-in Customer">
                </div>
                <div class="form-group">
                    <label for="saleNote">Note (optional)</label>
                    <textarea id="saleNote" class="input" rows="2" maxlength="500" placeholder="Add a note for this sale"></textarea>
                </div>

                <div style="border-top:1px solid var(--border);margin:8px 0 10px;"></div>
                <div id="cartItems" class="cart-items"></div>

                <div style="border-top:1px solid var(--border);margin:10px 0 14px;"></div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="discount">Discount</label>
                        <input id="discount" class="input" type="number" min="0" step="0.01" value="0">
                    </div>
                    <div class="form-group">
                        <label for="paymentMethod">Payment</label>
                        <select id="paymentMethod" class="input">
                            <option value="cash">Cash</option>
                            <option value="gcash">GCash</option>
                            <option value="card">Card</option>
                        </select>
                    </div>
                </div>

                <div class="form-group" id="cashGroup">
                    <label for="cashAmount">Cash received</label>
                    <input id="cashAmount" class="input" type="number" min="0" step="0.01" placeholder="0.00">
                    <span class="field-error" id="cashAmountError"></span>
                </div>

                <div id="gcashPanel" class="gcash-panel" style="display:none;">
                    <div class="gcash-qr">
                        @if ($gcashQr)
                            <img src="{{ str_starts_with($gcashQr, 'http') ? $gcashQr : asset($gcashQr) }}" alt="GCash QR code">
                        @else
                            <div class="gcash-qr-placeholder">
                                <x-icon name="qr" size="28" />
                                <span>GCash QR</span>
                                <small>Image coming soon</small>
                            </div>
                        @endif
                    </div>
                    <div class="gcash-meta">
                        <strong>{{ $gcashAccount['name'] ?: 'GCash' }}</strong>
                        <span>{{ $gcashAccount['number'] ?: '-' }}</span>
                        <span>Scan to pay <strong id="gcashAmount">0.00</strong></span>
                    </div>
                </div>

                <div class="summary-line"><span>Subtotal</span><span id="subtotalText">0.00</span></div>
                <div class="summary-line"><span>Discount</span><span id="discountText">0.00</span></div>
                <div class="summary-line"><span>Change</span><span id="changeText">0.00</span></div>
                <div class="summary-total"><span>Total</span><strong id="totalText">0.00</strong></div>

                <button type="button" id="checkoutBtn" class="btn btn-primary btn-block" style="margin-top:18px;padding:13px;"><x-icon name="check" /> Complete sale</button>
            </div>
        </section>
    </div>

    <!-- Open Register Modal -->
    <div class="register-modal" id="openRegisterModal" hidden>
        <div class="register-modal-card">
            <h3>Open Register</h3>
            <p class="register-hint">Previous closing cash: <strong id="previousClosingCash">₱0.00</strong></p>
            <div class="form-group">
                <label for="openingCashPaper">Cash (₱) <button type="button" class="clear-input-btn" data-clear="openingCashPaper">×</button></label>
                <input id="openingCashPaper" type="number" class="input" min="0" step="0.01" value="0">
            </div>
            <div class="form-group">
                <label for="openingCashCoins">Coins (₱) <button type="button" class="clear-input-btn" data-clear="openingCashCoins">×</button></label>
                <input id="openingCashCoins" type="number" class="input" min="0" step="0.01" value="0">
            </div>
            <div class="form-group">
                <label for="openingCash">Total Opening Amount (₱)</label>
                <input id="openingCash" type="number" class="input" min="0" step="0.01" value="0" readonly>
            </div>
            <div class="form-group">
                <label for="openingNote">Opening Note</label>
                <textarea id="openingNote" class="input" rows="3" placeholder="Optional note"></textarea>
            </div>
            <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
                <button type="button" class="btn btn-outline" id="cancelOpenRegisterBtn">Cancel</button>
                <button type="button" class="btn btn-primary" id="openRegisterBtn">Open Register</button>
            </div>
        </div>
    </div>

    <!-- Close Register Modal -->
    <div class="register-modal" id="closeRegisterModal" hidden>
        <div class="register-modal-card register-modal-wide">
            <h3>Close Register</h3>
            <div class="register-summary">
                <span id="closeRegisterSummary">0 orders: ₱0.00</span>
            </div>
            <div class="register-breakdown">
                <div><span>Expected Cash</span><strong id="expectedCash">₱0.00</strong></div>
                <div><span>Counted Cash</span><input id="countedCash" type="number" class="input" min="0" step="0.01" value="0"></div>
                <div><span>Difference</span><strong id="cashDifference">₱0.00</strong></div>
                <div class="register-difference-note is-balanced" id="cashDifferenceStatus">Balanced — cash tallies</div>
            </div>
            <div class="form-group">
                <label for="closingNote">Closing Note</label>
                <textarea id="closingNote" class="input" rows="3" placeholder="Optional note"></textarea>
            </div>
            <div style="display:flex;gap:8px;justify-content:space-between;margin-top:12px;flex-wrap:wrap;">
                <button type="button" class="btn btn-outline" id="printZReadingBtn">Daily Sale / Z-Reading</button>
                <div style="display:flex;gap:8px;">
                    <button type="button" class="btn btn-outline" id="discardCloseRegisterBtn">Discard</button>
                    <button type="button" class="btn btn-primary" id="confirmCloseRegisterBtn">Close Register</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@push('scripts')
<script>
    const products = @json($productData);
    const allProducts = @json($allProductData);
    const cart = new Map();
    const PRODUCTS_PER_PAGE = 10;
    let posProductPage = Math.max(1, Number(new URLSearchParams(window.location.search).get('product_page')) || 1);
    const receiptUrl = (id, mode) => '{{ route('pos.report.receipt', ['sale' => '__ID__', 'mode' => '__MODE__']) }}'
        .replace('__ID__', id)
        .replace('__MODE__', mode);

    const iconSvg = (paths) => '<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon">' + paths + '</svg>';
    const minusIcon = iconSvg('<path d="M5 12h14"/>');
    const plusIcon = iconSvg('<path d="M12 5v14"/><path d="M5 12h14"/>');
    const eyeIcon = iconSvg('<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M9 13h6"/><path d="M9 17h6"/>');
    const downloadIcon = iconSvg('<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 19h16"/>');
    const printIcon = iconSvg('<path d="M6 9V3h12v6"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6z"/>');
    const checkoutButtonHtml = document.getElementById('checkoutBtn').innerHTML;

    const money = (value) => '₱' + Number(value || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const formatQty = (value) => Number(value || 0).toLocaleString(undefined, {maximumFractionDigits: 2});
    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char]);
    const isWeightUnit = (unit) => ['kg', 'kgs', 'kilo', 'kilos', 'kilogram', 'kilograms'].includes(String(unit || '').trim().toLowerCase());

    function renderPosPagination(total, page, totalPages) {
        const pagination = document.getElementById('posPagination');
        if (!pagination) return;

        const first = total ? ((page - 1) * PRODUCTS_PER_PAGE) + 1 : 0;
        const last = Math.min(page * PRODUCTS_PER_PAGE, total);

        let start = 1;
        let end = totalPages;

        if (totalPages > 5) {
            start = Math.max(1, page - 2);
            end = Math.min(totalPages, page + 2);

            if (page <= 3) {
                start = 1;
                end = 5;
            } else if (page >= totalPages - 2) {
                start = totalPages - 4;
                end = totalPages;
            }
        }

        let links = '';

        links += page > 1
            ? `<button type="button" class="pagination-btn" data-pos-page="${page - 1}" aria-label="Previous page">&laquo;</button>`
            : '<span class="pagination-btn disabled" aria-hidden="true">&laquo;</span>';

        if (start > 1) {
            if (start > 2) links += '<span class="pagination-ellipsis" aria-hidden="true">...</span>';
            links += '<button type="button" class="pagination-btn" data-pos-page="1">1</button>';
        }

        for (let index = start; index <= end; index++) {
            links += index === page
                ? `<span class="pagination-btn active" aria-current="page">${index}</span>`
                : `<button type="button" class="pagination-btn" data-pos-page="${index}">${index}</button>`;
        }

        if (end < totalPages) {
            if (end < totalPages - 1) links += '<span class="pagination-ellipsis" aria-hidden="true">...</span>';
            links += `<button type="button" class="pagination-btn" data-pos-page="${totalPages}">${totalPages}</button>`;
        }

        links += page < totalPages
            ? `<button type="button" class="pagination-btn" data-pos-page="${page + 1}" aria-label="Next page">&raquo;</button>`
            : '<span class="pagination-btn disabled" aria-hidden="true">&raquo;</span>';

        pagination.innerHTML = `
            <nav class="pagination-nav" aria-label="Pagination">
                <div class="pagination-info">Showing ${first} to ${last} of ${total} results</div>
                ${totalPages > 1 ? `<div class="pagination-links">${links}</div>` : ''}
            </nav>`;
    }

    function renderProducts() {
        const search = document.getElementById('productSearch').value.trim().toLowerCase();
        const rows = document.getElementById('productRows');
        const pagination = document.getElementById('posPagination');
        rows.innerHTML = '';

        const visible = allProducts.filter((product) => {
            if (!search) return true;
            return [product.name, product.internal_reference, product.unit_type]
                .some((value) => String(value || '').toLowerCase().includes(search));
        });

        const totalPages = Math.max(1, Math.ceil(visible.length / PRODUCTS_PER_PAGE));
        posProductPage = Math.min(Math.max(1, posProductPage), totalPages);

        if (pagination) pagination.hidden = search !== '';

        if (!search) renderPosPagination(visible.length, posProductPage, totalPages);

        if (!visible.length) {
            rows.innerHTML = '<tr><td colspan="6" class="empty-state">No products match your search.</td></tr>';
            return;
        }

        const pageItems = search
            ? visible
            : visible.slice((posProductPage - 1) * PRODUCTS_PER_PAGE, posProductPage * PRODUCTS_PER_PAGE);

        pageItems.forEach((product) => {
            const row = document.createElement('tr');
            row.className = product.stock <= 0 ? 'out' : '';
            row.dataset.add = product.id;
            const stockClass = product.stock <= 0 ? 'badge-danger' : product.stock <= 5 ? 'badge-warning' : 'badge-success';
            row.innerHTML = `
                <td class="strong">${escapeHtml(product.name)}</td>
                <td>${escapeHtml(product.internal_reference)}</td>
                <td class="right">${money(product.price)}</td>
                <td class="right">${money(product.cost)}</td>
                <td class="center"><span class="badge ${stockClass}">${formatQty(product.stock)}</span></td>
                <td>${escapeHtml(product.unit_type || '-')}</td>`;
            rows.appendChild(row);
        });
    }

    const posPaginationEl = document.getElementById('posPagination');
    if (posPaginationEl) {
        posPaginationEl.addEventListener('click', (event) => {
            const button = event.target.closest('[data-pos-page]');
            if (!button) return;

            posProductPage = Number(button.dataset.posPage) || 1;
            renderProducts();

            const panel = document.querySelector('.pos-products-panel');
            if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    function cartTotals() {
        let subtotal = 0;
        let units = 0;
        cart.forEach((quantity, id) => {
            const product = allProducts.find((item) => item.id === id);
            if (!product) return;
            subtotal += product.price * quantity;
            units += quantity;
        });
        subtotal = Math.round(subtotal * 100) / 100;
        units = Math.round(units * 100) / 100;
        const discount = Math.min(Number(document.getElementById('discount').value) || 0, subtotal);
        const total = Math.max(0, subtotal - discount);
        const cash = Number(document.getElementById('cashAmount').value) || 0;
        return { subtotal, discount, total, units, change: Math.max(0, cash - total) };
    }

    function syncCartSummary() {
        const totals = cartTotals();
        document.getElementById('cartCount').textContent = formatQty(totals.units);
        const mobileCartCount = document.getElementById('posMobileCartCount');
        if (mobileCartCount) mobileCartCount.textContent = formatQty(totals.units);
        document.getElementById('subtotalText').textContent = money(totals.subtotal);
        document.getElementById('discountText').textContent = '- '.concat(money(totals.discount));
        document.getElementById('totalText').textContent = money(totals.total);
        document.getElementById('changeText').textContent = money(totals.change);
        document.getElementById('gcashAmount').textContent = money(totals.total);
    }

    function renderCart() {
        const container = document.getElementById('cartItems');
        container.innerHTML = '';

        if (!cart.size) {
            container.innerHTML = '<div class="empty-state">Tap a product to add it to this sale.</div>';
        }

        cart.forEach((quantity, id) => {
            const product = allProducts.find((item) => item.id === id);
            if (!product) return;
            const row = document.createElement('div');
            row.className = 'cart-item';
            row.innerHTML = `
                <div>
                    <div class="cart-item-name">${escapeHtml(product.name)}</div>
                    <div class="cart-item-price">${money(product.price)} x ${formatQty(quantity)}</div>
                </div>
                <div class="cart-item-actions">
                    <div class="qty-controls">
                        <button type="button" class="qty-btn" data-minus="${id}">${minusIcon}</button>
                        <input type="number" class="qty-input" data-qty="${id}" min="${isWeightUnit(product.unit_type) ? '0.01' : '1'}" step="${isWeightUnit(product.unit_type) ? '0.01' : '1'}" max="${isWeightUnit(product.unit_type) ? product.stock : Math.floor(product.stock)}" value="${quantity}" aria-label="Quantity for ${escapeHtml(product.name)}">
                        <button type="button" class="qty-btn" data-plus="${id}">${plusIcon}</button>
                    </div>
                    <strong>${money(product.price * quantity)}</strong>
                </div>`;
            container.appendChild(row);
        });

        syncCartSummary();
    }

    function addToCart(id) {
        const product = allProducts.find((item) => item.id === id);
        if (!product) return;
        if (product.stock <= 0) {
            Swal.fire({ icon: 'warning', title: 'Out of stock', text: product.name + ' is no longer available.', timer: 1800, showConfirmButton: false });
            return;
        }
        const current = cart.get(id) || 0;
        const stockLimit = isWeightUnit(product.unit_type) ? product.stock : Math.floor(product.stock);
        if (current >= stockLimit) {
            Swal.fire({ icon: 'warning', title: 'Stock limit', text: 'Only ' + formatQty(stockLimit) + ' unit(s) of ' + product.name + ' are available.', timer: 2000, showConfirmButton: false });
            return;
        }
        const increment = isWeightUnit(product.unit_type) ? 0.1 : 1;
        cart.set(id, Math.min(Number((current + increment).toFixed(2)), stockLimit));
        renderCart();
    }

    function setQuantity(id, next) {
        const product = allProducts.find((item) => item.id === id);
        if (!product) return;
        const stockLimit = isWeightUnit(product.unit_type) ? product.stock : Math.floor(product.stock);
        const qty = Number(Number(next).toFixed(2));
        if (!Number.isFinite(qty) || qty <= 0) {
            cart.delete(id);
            renderCart();
            return;
        }
        if (!isWeightUnit(product.unit_type) && Math.abs(qty - Math.round(qty)) > 0.000001) {
            Swal.fire({ icon: 'warning', title: 'Whole numbers only', text: product.name + ' is sold in whole units.', timer: 1800, showConfirmButton: false });
            renderCart();
            return;
        }
        if (qty > stockLimit) {
            cart.set(id, stockLimit);
            Swal.fire({ icon: 'warning', title: 'Stock limit', text: 'Only ' + formatQty(stockLimit) + ' unit(s) available.' });
            renderCart();
            return;
        }
        cart.set(id, qty);
        renderCart();
    }

    function changeQuantity(id, delta) {
        const current = cart.get(id) || 0;
        setQuantity(id, current + delta);
    }

    function toggleCashField() {
        const method = document.getElementById('paymentMethod').value;
        document.getElementById('cashGroup').style.display = method === 'cash' ? 'block' : 'none';
        document.getElementById('gcashPanel').style.display = method === 'gcash' ? 'flex' : 'none';
        clearCashError();
        renderCart();
    }

    function clearCashError() {
        const input = document.getElementById('cashAmount');
        const err = document.getElementById('cashAmountError');
        input.classList.remove('input-error');
        if (err) err.textContent = '';
    }

    function reviewSale() {
        clearCashError();
        const items = [...cart.entries()].map(([id, quantity]) => ({ id, quantity }));
        if (!items.length) {
            window.swalTopRight({ icon: 'warning', title: 'Add at least one item before completing the sale.' });
            return;
        }

        const invalidWhole = items.find(({ id, quantity }) => {
            const product = allProducts.find((item) => item.id === id);
            return product && !isWeightUnit(product.unit_type) && Math.abs(quantity - Math.round(quantity)) > 0.000001;
        });

        if (invalidWhole) {
            const product = allProducts.find((item) => item.id === invalidWhole.id);
            Swal.fire({ icon: 'warning', title: 'Whole numbers only', text: (product?.name || 'This item') + ' must be sold in whole units.' });
            return;
        }

        const totals = cartTotals();
        const method = document.getElementById('paymentMethod').value;
        const cashInput = document.getElementById('cashAmount');
        const cash = method === 'cash' ? Number(cashInput.value) || 0 : totals.total;
        if (method === 'cash' && cashInput.value.trim() === '') {
            cashInput.classList.add('input-error');
            document.getElementById('cashAmountError').textContent = 'Cash received is required.';
            cashInput.focus();
            return;
        }
        if (cash < totals.total) {
            cashInput.classList.add('input-error');
            document.getElementById('cashAmountError').textContent = 'Cash received must cover the total.';
            cashInput.focus();
            return;
        }

        const customer = document.getElementById('customerName').value.trim() || 'Walk-in Customer';
        const note = document.getElementById('saleNote').value.trim();
        const rows = items.map(({ id, quantity }) => {
            const product = allProducts.find((item) => item.id === id);
            return `<tr><td>${escapeHtml(product.name)}</td><td style="text-align:center;">${formatQty(quantity)}</td><td style="text-align:right;">${money(product.price * quantity)}</td></tr>`;
        }).join('');

        Swal.fire({
            icon: 'question',
            title: 'Review sale',
            html: `
                <p style="margin:0 0 10px;text-align:left;font-size:12px;color:#6b7280;">
                    Customer: <strong>${escapeHtml(customer)}</strong><br>
                    Payment: <strong>${escapeHtml(method.toUpperCase())}</strong>${note ? `<br>Note: <strong>${escapeHtml(note)}</strong>` : ''}
                </p>
                <table class="receipt-table">
                    <thead><tr><th style="text-align:left;">Item</th><th style="text-align:center;">Qty</th><th style="text-align:right;">Amount</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
                <div style="text-align:left;margin-top:10px;font-size:13px;">
                    <div style="display:flex;justify-content:space-between;"><span>Subtotal</span><span>${money(totals.subtotal)}</span></div>
                    <div style="display:flex;justify-content:space-between;"><span>Discount</span><span>- ${money(totals.discount)}</span></div>
                    <div style="display:flex;justify-content:space-between;font-weight:800;"><span>Total</span><span>${money(totals.total)}</span></div>
                    <div style="display:flex;justify-content:space-between;color:#6b7280;"><span>Cash</span><span>${money(cash)}</span></div>
                    <div style="display:flex;justify-content:space-between;color:#6b7280;"><span>Change</span><span>${money(cash - totals.total)}</span></div>
                </div>
                <p style="margin:12px 0 0;font-size:12px;color:#6b7280;">Confirming will save the sale, update inventory, and open the receipt PDF.</p>`,
            width: 600,
            showCancelButton: true,
            confirmButtonText: 'Confirm sale',
            cancelButtonText: 'Back to edit',
            reverseButtons: true,
        }).then((result) => {
            if (result.isConfirmed) confirmSale(items);
        });
    }

    function sendToRawBT(base64) {
        if (!base64) return false;
        try {
            const iframe = document.createElement('iframe');
            iframe.style.display = 'none';
            iframe.src = 'rawbt:base64,' + base64;
            document.body.appendChild(iframe);
            setTimeout(() => iframe.remove(), 2000);
            return true;
        } catch (e) {
            console.error('RawBT print failed:', e);
            return false;
        }
    }

    async function confirmSale(items) {
        const button = document.getElementById('checkoutBtn');
        button.disabled = true;
        button.textContent = 'Saving sale...';

        try {
            const response = await fetch('{{ route('pos.checkout') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({
                    items,
                    customer_name: document.getElementById('customerName').value.trim() || 'Walk-in Customer',
                    note: document.getElementById('saleNote').value.trim(),
                    discount: document.getElementById('discount').value,
                    payment_method: document.getElementById('paymentMethod').value,
                    cash_amount: document.getElementById('cashAmount').value,
                }),
            });
            const data = await response.json().catch(() => null);

            if (!response.ok) {
                const message = data?.errors
                    ? Object.values(data.errors).flat().join('\n')
                    : (data?.message || 'The sale could not be completed.');
                Swal.fire({ icon: 'error', title: 'Checkout failed', text: message });
                return;
            }

            const sale = data?.sale;
            if (!sale) {
                throw new Error('Invalid checkout response.');
            }

            const viewUrl = receiptUrl(sale.id, 'stream');
            const downloadUrl = receiptUrl(sale.id, 'download');
            const printUrl = receiptUrl(sale.id, 'print');

            const result = await Swal.fire({
                icon: 'success',
                title: 'Sale completed',
                html: `
                    <p style="margin:0;">${escapeHtml(sale.invoice_number)} &bull; ${escapeHtml(sale.customer_name)}</p>
                    <p style="margin:8px 0 0;font-size:12px;color:#6b7280;">You can view, download, or print the receipt manually.</p>
                    <div style="display:flex;gap:6px;justify-content:center;flex-wrap:wrap;margin-top:14px;">
                        <a class="btn btn-view btn-sm" target="_blank" rel="noopener" href="${viewUrl}">${eyeIcon} View receipt</a>
                        <a class="btn btn-download btn-sm" href="${downloadUrl}">${downloadIcon} Download</a>
                        <button type="button" class="btn btn-print btn-sm" id="printReceiptBtn">${printIcon} Print receipt</button>
                        ${sale.rawbt ? `<button type="button" class="btn btn-outline btn-sm" id="reprintRawbtBtn">${printIcon} Bluetooth print</button>` : ''}
                    </div>`,
                width: 520,
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => {
                    document.getElementById('printReceiptBtn')?.addEventListener('click', () => window.open(printUrl, '_blank', 'noopener'));
                    document.getElementById('reprintRawbtBtn')?.addEventListener('click', () => sendToRawBT(sale.rawbt));
                },
                confirmButtonText: 'Start new sale',
            });
            if (result.isConfirmed) {
                if (document.fullscreenElement) {
                    sessionStorage.setItem('posRestoreFullscreen', '1');
                }
                window.location.reload();
            }
        } catch (error) {
            console.error('Checkout error:', error);
            const message = error?.message && error.message !== 'Invalid checkout response.'
                ? error.message
                : 'Sale could not be completed. Please check your connection and try again.';
            Swal.fire({ icon: 'error', title: 'Checkout error', text: message });
        } finally {
            button.disabled = false;
            button.innerHTML = checkoutButtonHtml;
        }
    }

    document.getElementById('productGrid').addEventListener('click', (event) => {
        const card = event.target.closest('[data-add]');
        if (card) addToCart(Number(card.dataset.add));
    });

    const cartItemsEl = document.getElementById('cartItems');
    cartItemsEl.addEventListener('click', (event) => {
        const minus = event.target.closest('[data-minus]');
        const plus = event.target.closest('[data-plus]');
        if (minus) {
            const product = allProducts.find((item) => item.id === Number(minus.dataset.minus));
            changeQuantity(Number(minus.dataset.minus), isWeightUnit(product?.unit_type) ? -0.1 : -1);
        }
        if (plus) {
            const product = allProducts.find((item) => item.id === Number(plus.dataset.plus));
            changeQuantity(Number(plus.dataset.plus), isWeightUnit(product?.unit_type) ? 0.1 : 1);
        }
    });
    cartItemsEl.addEventListener('input', (event) => {
        const input = event.target.closest('[data-qty]');
        if (!input) return;

        const id = Number(input.dataset.qty);
        const product = allProducts.find((item) => item.id === id);
        if (!product) return;

        const max = isWeightUnit(product.unit_type) ? product.stock : Math.floor(product.stock);
        let value = Number(input.value);

        if (input.value === '' || !Number.isFinite(value)) return;

        if (value > max) {
            value = max;
            input.value = String(max);
        }

        if (value <= 0) return;

        value = Number(value.toFixed(2));
        cart.set(id, value);

        const row = input.closest('.cart-item');
        if (row) {
            const priceLine = row.querySelector('.cart-item-price');
            if (priceLine) priceLine.textContent = money(product.price) + ' x ' + formatQty(value);
            const lineTotal = row.querySelector('.cart-item-actions > strong');
            if (lineTotal) lineTotal.textContent = money(product.price * value);
        }

        syncCartSummary();
    });
    cartItemsEl.addEventListener('change', (event) => {
        const input = event.target.closest('[data-qty]');
        if (input) setQuantity(Number(input.dataset.qty), input.value);
    });
    cartItemsEl.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target.closest('[data-qty]')) {
            event.preventDefault();
            event.target.blur();
        }
    });

    document.getElementById('productSearch').addEventListener('input', () => {
        posProductPage = 1;
        renderProducts();
    });
    document.getElementById('posProductForm').addEventListener('submit', (event) => {
        event.preventDefault();
        posProductPage = 1;
        renderProducts();
    });
    document.getElementById('discount').addEventListener('input', renderCart);
    document.getElementById('cashAmount').addEventListener('input', () => { clearCashError(); renderCart(); });
    document.getElementById('paymentMethod').addEventListener('change', toggleCashField);
    document.getElementById('clearCart').addEventListener('click', () => {
        if (!cart.size) return;
        Swal.fire({
            icon: 'question',
            title: 'Clear cart?',
            text: 'All selected items will be removed.',
            showCancelButton: true,
            confirmButtonText: 'Yes, clear it',
        }).then((result) => {
            if (result.isConfirmed) {
                cart.clear();
                renderCart();
            }
        });
    });
    document.getElementById('checkoutBtn').addEventListener('click', reviewSale);

    // ---------- Register session handling ----------
    let currentRegisterSession = null;

    const openRegisterModal = document.getElementById('openRegisterModal');
    const closeRegisterModal = document.getElementById('closeRegisterModal');
    const cashInOutModal = document.getElementById('cashInOutModal');
    const closeRegisterBtn = document.getElementById('closeRegisterBtn');
    const openRegisterHeaderBtn = document.getElementById('openRegisterHeaderBtn');
    const posLayout = document.getElementById('posLayout');
    const posRegisterCard = document.getElementById('posRegisterCard');
    const posRegisterActionButton = document.getElementById('posRegisterActionButton');
    const checkoutButton = document.getElementById('checkoutBtn');
    const posMobileTabs = document.getElementById('posMobileTabs');

    function setPosMobileView(view) {
        if (!posLayout) return;
        const isCart = view === 'cart';
        posLayout.classList.toggle('pos-mobile-view-cart', isCart);
        posLayout.classList.toggle('pos-mobile-view-products', !isCart);
        if (posMobileTabs) {
            posMobileTabs.querySelectorAll('[data-pos-view]').forEach((btn) => {
                const active = btn.dataset.posView === view;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
        }
    }

    if (posMobileTabs) {
        posMobileTabs.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-pos-view]');
            if (btn) setPosMobileView(btn.dataset.posView);
        });
    }

    async function loadRegisterStatus() {
        try {
            const response = await fetch('{{ route('pos.register.status') }}', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await response.json();

            currentRegisterSession = data.open ? data.session : null;

            if (data.open) {
                openRegisterModal.hidden = true;
                if (openRegisterHeaderBtn) openRegisterHeaderBtn.style.display = 'none';
                closeRegisterBtn.style.display = '';
                checkoutButton.disabled = false;
                if (posRegisterActionButton) posRegisterActionButton.textContent = 'Continue Selling';
                if (posLayout) posLayout.hidden = true;
                if (posRegisterCard) posRegisterCard.hidden = false;
            } else {
                openRegisterModal.hidden = true;
                if (openRegisterHeaderBtn) openRegisterHeaderBtn.style.display = '';
                closeRegisterBtn.style.display = 'none';
                checkoutButton.disabled = true;
                if (posLayout) posLayout.hidden = true;
                if (posRegisterCard) posRegisterCard.hidden = false;
                if (posRegisterActionButton) posRegisterActionButton.textContent = 'Open Register';
                document.getElementById('previousClosingCash').textContent = money(data.previous_closing_cash || 0);
            }
        } catch (error) {
            openRegisterModal.hidden = true;
            if (openRegisterHeaderBtn) openRegisterHeaderBtn.style.display = '';
            checkoutButton.disabled = true;
            if (posLayout) posLayout.hidden = true;
            if (posRegisterCard) posRegisterCard.hidden = false;
            if (posRegisterActionButton) posRegisterActionButton.textContent = 'Open Register';
        }
    }

    if (openRegisterHeaderBtn) {
        openRegisterHeaderBtn.addEventListener('click', () => {
            openRegisterModal.hidden = false;
        });
    }

    posRegisterActionButton.addEventListener('click', () => {
        if (currentRegisterSession) {
            if (posRegisterCard) posRegisterCard.hidden = true;
            if (posLayout) posLayout.hidden = false;
            setPosMobileView('products');
        } else {
            openRegisterModal.hidden = false;
        }
    });

    const posCardMenuBtn = document.getElementById('posCardMenuBtn');
    const posCardMenuDropdown = document.getElementById('posCardMenuDropdown');
    posCardMenuBtn.addEventListener('click', (event) => {
        event.stopPropagation();
        const open = posCardMenuDropdown.hidden;
        posCardMenuDropdown.hidden = !open;
        posCardMenuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', (event) => {
        if (!posCardMenuDropdown.hidden && !event.target.closest('.pos-card-menu')) {
            posCardMenuDropdown.hidden = true;
            posCardMenuBtn.setAttribute('aria-expanded', 'false');
        }
    });

    document.getElementById('cancelOpenRegisterBtn').addEventListener('click', () => {
        openRegisterModal.hidden = true;
    });

    document.getElementById('openRegisterBtn').addEventListener('click', async () => {
        const openingCash = Number(document.getElementById('openingCash').value) || 0;
        const openingNote = document.getElementById('openingNote').value.trim();

        try {
            const response = await fetch('{{ route('pos.register.open') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ opening_cash: openingCash, opening_note: openingNote }),
            });
            const data = await response.json();
            if (!response.ok) {
                Swal.fire({ icon: 'error', title: 'Unable to open register', text: data.message || 'Please try again.' });
                return;
            }
            await loadRegisterStatus();
            if (currentRegisterSession) {
                if (posRegisterCard) posRegisterCard.hidden = true;
                if (posLayout) posLayout.hidden = false;
                setPosMobileView('products');
            }
            Swal.fire({ icon: 'success', title: 'Register opened', timer: 1500, showConfirmButton: false });
        } catch (error) {
            Swal.fire({ icon: 'error', title: 'Unable to open register' });
        }
    });

    closeRegisterBtn.addEventListener('click', async () => {
        if (!currentRegisterSession) return;

        try {
            const response = await fetch('{{ route('pos.register.status') }}', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await response.json();

            if (data.open && data.session) currentRegisterSession = data.session;
        } catch (error) {
            // Keep the last known session totals if the refresh fails.
        }

        const totalSales = Number(currentRegisterSession.total_sales || 0);
        const cashIn = Number(currentRegisterSession.cash_in_total || 0);
        const cashOut = Number(currentRegisterSession.cash_out_total || 0);
        const expected = Number(currentRegisterSession.opening_cash || 0) + totalSales + cashIn - cashOut;

        document.getElementById('closeRegisterSummary').textContent = (currentRegisterSession.order_count || 0) + ' orders: ' + money(totalSales);
        document.getElementById('expectedCash').textContent = money(expected);

        updateDifference();
        closeRegisterModal.hidden = false;
    });

    document.getElementById('discardCloseRegisterBtn').addEventListener('click', () => {
        closeRegisterModal.hidden = true;
    });

    function updateDifference() {
        const counted = Number(document.getElementById('countedCash').value) || 0;
        const expectedText = document.getElementById('expectedCash').textContent.replace(/[^\d.]/g, '');
        const expected = Number(expectedText) || 0;
        const difference = counted - expected;
        const el = document.getElementById('cashDifference');
        const status = document.getElementById('cashDifferenceStatus');
        el.textContent = money(difference);

        if (difference < 0) {
            el.style.color = '#dc2626';
            status.textContent = 'Short by ' + money(Math.abs(difference));
            status.className = 'register-difference-note is-short';
        } else if (difference > 0) {
            el.style.color = '#16a34a';
            status.textContent = 'Overage by ' + money(difference);
            status.className = 'register-difference-note is-over';
        } else {
            el.style.color = '#1f2937';
            status.textContent = 'Balanced — cash tallies';
            status.className = 'register-difference-note is-balanced';
        }
    }

    document.getElementById('countedCash').addEventListener('input', updateDifference);

    document.getElementById('confirmCloseRegisterBtn').addEventListener('click', async () => {
        if (!currentRegisterSession) return;
        const countedCash = Number(document.getElementById('countedCash').value) || 0;
        const closingNote = document.getElementById('closingNote').value.trim();

        try {
            const response = await fetch('{{ route('pos.register.close') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    session_id: currentRegisterSession.id,
                    counted_cash: countedCash,
                    closing_note: closingNote,
                }),
            });
            const data = await response.json();
            if (!response.ok) {
                Swal.fire({ icon: 'error', title: 'Unable to close register', text: data.message || 'Please try again.' });
                return;
            }
            closeRegisterModal.hidden = true;
            await loadRegisterStatus();
            const diff = Number(data.difference || 0);
            const diffText = diff < 0
                ? 'Short by ' + money(Math.abs(diff))
                : (diff > 0 ? 'Overage by ' + money(diff) : 'Balanced — cash tallies');
            Swal.fire({ icon: 'success', title: 'Register closed', text: diffText, timer: 2400, showConfirmButton: false });
        } catch (error) {
            Swal.fire({ icon: 'error', title: 'Unable to close register' });
        }
    });

    document.getElementById('printZReadingBtn').addEventListener('click', () => {
        window.print();
    });

    // Lock checkout when register is closed.
    const originalCheckout = window.checkoutLocked || false;
    checkoutButton.addEventListener('click', (event) => {
        if (!currentRegisterSession) {
            event.preventDefault();
            event.stopImmediatePropagation();
            openRegisterModal.hidden = false;
        }
    }, true);

    function updateOpeningCashTotal() {
        const paper = Number(document.getElementById('openingCashPaper')?.value) || 0;
        const coins = Number(document.getElementById('openingCashCoins')?.value) || 0;
        document.getElementById('openingCash').value = Number((paper + coins).toFixed(2));
    }

    ['openingCashPaper', 'openingCashCoins'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', updateOpeningCashTotal);
    });

    document.querySelectorAll('.clear-input-btn').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.clear);
            if (!input) return;
            input.value = 0;
            input.dispatchEvent(new Event('input'));
        });
    });

    const peso = (value, min = 2) => '\u20b1' + Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: min, maximumFractionDigits: 2 });
    const openingBalance = @json((float) $posRegister['opening_balance']);
    const soldTotal = @json((float) $posRegister['sold_total']);
    const soldOrders = @json((int) $posRegister['sold_orders']);

    function renderPosRegisterStatsChart() {
        const canvas = document.getElementById('posRegisterStatsChart');
        const Chart = window.Chart;
        if (!canvas || !Chart) return;
        if (typeof Chart.getChart === 'function') {
            const existing = Chart.getChart(canvas);
            if (existing) existing.destroy();
        }
        const ctx = canvas.getContext('2d');
        const gradient = ctx.createLinearGradient(0, 0, 0, 220);
        gradient.addColorStop(0, 'rgba(124, 58, 237, 0.2)');
        gradient.addColorStop(1, 'rgba(124, 58, 237, 0)');

        new Chart(canvas, {
            data: {
                labels: ['Opening balance', 'Sold (' + soldOrders + ' orders)'],
                datasets: [
                    {
                        type: 'bar',
                        label: 'Session summary',
                        data: [openingBalance, soldTotal],
                        backgroundColor: ['rgba(148, 163, 184, 0.6)', 'rgba(124, 58, 237, 0.6)'],
                        hoverBackgroundColor: ['#94a3b8', '#7c3aed'],
                        borderColor: ['#94a3b8', '#7c3aed'],
                        borderWidth: 1,
                        borderRadius: 4,
                        barPercentage: 0.55,
                        categoryPercentage: 0.75,
                        maxBarThickness: 18,
                        order: 2,
                    },
                    {
                        type: 'line',
                        label: 'Trend',
                        data: [openingBalance, soldTotal],
                        borderColor: '#7c3aed',
                        backgroundColor: gradient,
                        fill: true,
                        tension: 0.35,
                        pointRadius: 2,
                        pointHoverRadius: 5,
                        pointBackgroundColor: '#7c3aed',
                        borderWidth: 2,
                        order: 1,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#111827',
                        padding: 10,
                        callbacks: {
                            label: (ctx) => ctx.dataset.label + ': ' + peso(ctx.parsed && ctx.parsed.y),
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { maxRotation: 0, minRotation: 0, autoSkip: false, font: { size: 9 }, color: '#6b7280' },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#eef2f7' },
                        ticks: { maxTicksLimit: 5, font: { size: 9 }, color: '#6b7280', callback: (value) => peso(value, 0) },
                    },
                },
            },
        });
    }

    document.addEventListener('chartjs:ready', renderPosRegisterStatsChart);
    document.addEventListener('DOMContentLoaded', renderPosRegisterStatsChart);
    renderPosRegisterStatsChart();

    const trendLabels = @json($posRegister['trend_labels']);
    const trendValues = @json($posRegister['trend_values']);
    const registerLabels = @json($posRegister['register_labels']);
    const registerOpening = @json($posRegister['register_opening']);
    const registerClosing = @json($posRegister['register_closing']);

    function renderPosSalesSparkline() {
        const canvas = document.getElementById('posSalesSparkline');
        const Chart = window.Chart;
        if (!canvas || !Chart) return;
        if (typeof Chart.getChart === 'function') {
            const existing = Chart.getChart(canvas);
            if (existing) existing.destroy();
        }
        const ctx = canvas.getContext('2d');
        const gradient = ctx.createLinearGradient(0, 0, 0, 220);
        gradient.addColorStop(0, 'rgba(124, 86, 108, 0.25)');
        gradient.addColorStop(1, 'rgba(124, 86, 108, 0)');

        new Chart(canvas, {
            type: 'line',
            data: {
                labels: trendLabels,
                datasets: [{
                    label: 'POS sales',
                    data: trendValues,
                    borderColor: '#7c566c',
                    backgroundColor: gradient,
                    borderWidth: 2,
                    fill: true,
                    tension: 0.35,
                    spanGaps: true,
                    pointRadius: 2,
                    pointHoverRadius: 5,
                    pointBackgroundColor: '#7c566c',
                    pointBorderColor: '#7c566c',
                    pointHoverBackgroundColor: '#7c566c',
                    pointBorderWidth: 0,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#111827',
                        padding: 10,
                        displayColors: false,
                        callbacks: {
                            title: (items) => items[0]?.label || '',
                            label: (ctx) => peso(ctx.parsed && ctx.parsed.y),
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { maxRotation: 45, minRotation: 0, autoSkip: true, maxTicksLimit: 5, font: { size: 9 }, color: '#6b7280' },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#eef2f7' },
                        ticks: { maxTicksLimit: 5, font: { size: 9 }, color: '#6b7280', callback: (value) => peso(value, 0) },
                    },
                },
            },
        });
    }

    document.addEventListener('chartjs:ready', renderPosSalesSparkline);
    document.addEventListener('DOMContentLoaded', renderPosSalesSparkline);
    renderPosSalesSparkline();

    function renderPosRegisterSessionsChart() {
        const canvas = document.getElementById('posRegisterSessionsChart');
        const Chart = window.Chart;
        if (!canvas || !Chart) return;
        if (typeof Chart.getChart === 'function') {
            const existing = Chart.getChart(canvas);
            if (existing) existing.destroy();
        }
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: registerLabels,
                datasets: [
                    {
                        label: 'Opening cash',
                        data: registerOpening,
                        backgroundColor: 'rgba(100, 116, 139, 0.6)',
                        hoverBackgroundColor: '#64748b',
                        borderColor: '#64748b',
                        borderWidth: 1,
                        borderRadius: 4,
                        barPercentage: 0.7,
                        categoryPercentage: 0.7,
                        maxBarThickness: 16,
                    },
                    {
                        label: 'Closing cash',
                        data: registerClosing,
                        backgroundColor: 'rgba(22, 163, 74, 0.6)',
                        hoverBackgroundColor: '#16a34a',
                        borderColor: '#16a34a',
                        borderWidth: 1,
                        borderRadius: 4,
                        barPercentage: 0.7,
                        categoryPercentage: 0.7,
                        maxBarThickness: 16,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, font: { size: 10 }, color: '#6b7280' },
                    },
                    tooltip: {
                        backgroundColor: '#111827',
                        padding: 10,
                        callbacks: {
                            label: (ctx) => ctx.dataset.label + ': ' + peso(ctx.parsed && ctx.parsed.y),
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { maxRotation: 45, minRotation: 0, autoSkip: true, maxTicksLimit: 5, font: { size: 9 }, color: '#6b7280' },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#eef2f7' },
                        ticks: { maxTicksLimit: 5, font: { size: 9 }, color: '#6b7280', callback: (value) => peso(value, 0) },
                    },
                },
            },
        });
    }

    document.addEventListener('chartjs:ready', renderPosRegisterSessionsChart);
    document.addEventListener('DOMContentLoaded', renderPosRegisterSessionsChart);
    renderPosRegisterSessionsChart();

    loadRegisterStatus();

    renderProducts();
    toggleCashField();

    const posProductsFeedUrl = '{{ route('pos.products.feed') }}';

    async function refreshPosProducts() {
        const response = await fetch(posProductsFeedUrl, { headers: { 'Accept': 'application/json' } });
        if (!response.ok) return;
        const data = await response.json();
        allProducts.splice(0, allProducts.length, ...data);
        renderProducts();
    }

    window.addEventListener('storage', (event) => {
        if (event.key === 'inventory:updated') {
            refreshPosProducts();
        }
    });
</script>
@endpush
