@extends('layouts.app')

@section('title', 'Orders')
@section('heading', 'Orders')
@section('subheading', 'View completed POS sales and process refunds')

@section('content')
    <div class="grid grid-3" style="margin-bottom:16px;">
        <div class="card stat-card">
            <div><div class="stat-label">Transactions Today</div><div class="stat-value" id="ordersCustomersToday">0</div></div>
            <div class="stat-icon blue"><x-icon name="receipt" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Today's Orders Total</div><div class="stat-value" id="ordersSalesToday">₱0.00</div></div>
            <div class="stat-icon green"><x-icon name="peso" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Refunded Today</div><div class="stat-value" id="ordersRefundedToday">₱0.00</div></div>
            <div class="stat-icon red"><x-icon name="reset" size="20" /></div>
        </div>
    </div>

    <div class="orders-layout">
        <section class="card orders-list-card">
            <div class="card-header">
                <div>
                    <h2>Orders</h2>
                    <p>Completed POS purchases</p>
                </div>
                <div class="orders-filters">
                    <div style="min-width:240px;">
                        <x-odoo-search id="ordersSearch" name="q" :value="''" placeholder="Search receipt or customer" :submit-on-clear="true" />
                    </div>
                    <select id="ordersStatus" class="input" style="width:180px;">
                        <option value="">All statuses</option>
                        <option value="paid">Paid</option>
                        <option value="partially_refunded">Partially Refunded</option>
                        <option value="refunded">Refunded</option>
                    </select>
                    <input type="date" id="ordersFrom" class="input" style="width:160px;" title="From date">
                    <input type="date" id="ordersTo" class="input" style="width:160px;" title="To date">
                    <button type="button" class="btn btn-outline btn-sm" id="ordersTodayPill">Today</button>
                </div>
            </div>
            <div class="table-wrap">
                <table class="orders-table">
                    <thead>
                        <tr>
                            <th>Receipt #</th>
                            <th>Customer</th>
                            <th>Date & Time</th>
                            <th class="center">Items</th>
                            <th class="right">Total</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="ordersTableBody">
                        <tr><td colspan="7" class="empty-state">Loading orders...</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="card-body" style="padding-top:0;display:flex;justify-content:space-between;align-items:center;gap:12px;">
                <button type="button" class="btn btn-outline btn-sm" id="ordersPrev">Previous</button>
                <span id="ordersPageInfo">Page 1</span>
                <button type="button" class="btn btn-outline btn-sm" id="ordersNext">Next</button>
            </div>
        </section>

        <section class="card orders-detail-card">
            <div class="card-header">
                <div>
                    <h2>Order Details</h2>
                    <p>Select product(s) to refund and set quantity</p>
                </div>
            </div>
            <div class="card-body" id="orderDetailBody">
                <div class="empty-state">Select an order to view details.</div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
<script>
    const money = (value) => '₱' + Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const formatQty = (value) => Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char]);
    const isWeightUnit = (unit) => ['kg', 'kgs', 'kilo', 'kilos', 'kilogram', 'kilograms'].includes(String(unit || '').trim().toLowerCase());

    const ordersState = { page: 1, search: '', status: '', today: false, from: '', to: '', selected: null, orders: [] };

    const ordersSearch = document.getElementById('ordersSearch');
    const ordersStatus = document.getElementById('ordersStatus');
    const ordersFrom = document.getElementById('ordersFrom');
    const ordersTo = document.getElementById('ordersTo');
    const ordersTodayPill = document.getElementById('ordersTodayPill');
    const ordersPrev = document.getElementById('ordersPrev');
    const ordersNext = document.getElementById('ordersNext');
    const ordersPageInfo = document.getElementById('ordersPageInfo');
    const ordersTableBody = document.getElementById('ordersTableBody');
    const orderDetailBody = document.getElementById('orderDetailBody');
    const ordersCustomersToday = document.getElementById('ordersCustomersToday');
    const ordersSalesToday = document.getElementById('ordersSalesToday');
    const ordersRefundedToday = document.getElementById('ordersRefundedToday');

    orderDetailBody.addEventListener('focusin', (event) => {
        const input = event.target.closest('.order-refund-qty');
        if (input && (input.value === '0' || input.value === '0.00')) {
            input.value = '';
        }
    });

    orderDetailBody.addEventListener('input', (event) => {
        const input = event.target.closest('.order-refund-qty');
        if (!input) return;

        let value = input.value.replace(/^0+(?=\d)/, '');
        const max = Number(input.dataset.max);

        if (value !== '' && Number.isFinite(max) && Number(value) > max) {
            value = String(max);
        }

        if (value !== input.value) {
            input.value = value;
        }
    });

    orderDetailBody.addEventListener('change', (event) => {
        const input = event.target.closest('.order-refund-qty');
        if (!input) return;

        const max = Number(input.dataset.max);
        if (input.value !== '' && Number.isFinite(max) && Number(input.value) > max) {
            input.value = String(max);
        }
    });

    function orderStatusClass(status) {
        if (status === 'refunded') return 'badge-danger';
        if (status === 'partially_refunded') return 'badge-warning';
        return 'badge-success';
    }

    async function loadOrders() {
        const params = new URLSearchParams();
        params.set('page', ordersState.page);
        if (ordersState.search) params.set('q', ordersState.search);
        if (ordersState.status) params.set('status', ordersState.status);
        if (ordersState.today) params.set('today', '1');
        if (ordersState.from) params.set('from', ordersState.from);
        if (ordersState.to) params.set('to', ordersState.to);

        try {
            const response = await fetch('{{ route('orders.data') }}?' + params.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json();

            ordersState.orders = data.orders || [];
            ordersCustomersToday.textContent = data.summary?.orders_today ?? 0;
            ordersSalesToday.textContent = money(data.summary?.sales_today ?? 0);
            ordersRefundedToday.textContent = money(data.summary?.refunded_today ?? 0);

            ordersTableBody.innerHTML = '';
            if (!ordersState.orders.length) {
                ordersTableBody.innerHTML = '<tr><td colspan="7" class="empty-state">No orders found.</td></tr>';
            } else {
                ordersState.orders.forEach((order) => {
                    const row = document.createElement('tr');
                    row.dataset.orderId = order.id;
                    row.innerHTML = `
                        <td><strong>${escapeHtml(order.invoice_number)}</strong></td>
                        <td>${escapeHtml(order.customer_name || 'Walk-in')}</td>
                        <td>${escapeHtml(order.created_at)}</td>
                        <td class="center">${order.items_count}</td>
                        <td class="right">
                            <strong>${money(order.total)}</strong>
                            ${Number(order.refunded_total) > 0 ? `<div class="order-refund-note">${money(order.refunded_total)} refunded</div>` : ''}
                        </td>
                        <td><span class="badge ${orderStatusClass(order.status)}">${escapeHtml(order.status_label)}</span></td>
                        <td><button type="button" class="btn btn-outline btn-sm" data-view-order="${order.id}">View / Refund</button></td>
                    `;
                    ordersTableBody.appendChild(row);
                });
            }

            ordersPageInfo.textContent = 'Page ' + (data.pagination?.current_page || 1) + ' of ' + (data.pagination?.last_page || 1);
            ordersPrev.disabled = (data.pagination?.current_page || 1) <= 1;
            ordersNext.disabled = (data.pagination?.current_page || 1) >= (data.pagination?.last_page || 1);
        } catch (error) {
            ordersTableBody.innerHTML = '<tr><td colspan="7" class="empty-state">Unable to load orders.</td></tr>';
        }
    }

    function selectOrder(orderId) {
        const order = ordersState.orders.find((item) => Number(item.id) === Number(orderId));
        if (!order) return;
        ordersState.selected = order;

        const rows = order.items.map((item) => {
            const refunded = Number(item.refunded_quantity) > 0;
            const fullyRefunded = Number(item.refundable_quantity) <= 0;
            const refundBadge = refunded
                ? `<span class="order-item-refunded">Refunded ${formatQty(item.refunded_quantity)}</span>`
                : '';

            return `
            <tr>
                <td><span class="order-item-name${refunded ? ' is-refunded' : ''}">${escapeHtml(item.product_name)}</span>${refundBadge}</td>
                <td class="center">${formatQty(item.quantity)}</td>
                <td class="center">${formatQty(item.refundable_quantity)}</td>
                <td class="right">${money(item.unit_price)}</td>
                <td class="right">${money(item.subtotal)}</td>
                <td>
                    ${fullyRefunded
                        ? '<span class="order-refund-disabled">Fully refunded</span>'
                        : `<input type="number" class="qty-input order-refund-qty" data-sale-item="${item.id}" data-max="${item.refundable_quantity}" data-weight="${item.is_weight ? '1' : '0'}" min="${item.is_weight ? '0.01' : '1'}" max="${item.refundable_quantity}" step="${item.is_weight ? '0.01' : '1'}" value="" placeholder="0" inputmode="decimal" style="width:84px;">`}
                </td>
            </tr>`;
        }).join('');

        orderDetailBody.innerHTML = `
            <div style="margin-bottom:12px;">
                <strong>${escapeHtml(order.invoice_number)}</strong>
                <span style="color:#6b7280;font-size:12px;"> · ${escapeHtml(order.created_at)}</span>
                <div style="margin-top:4px;">Customer: <strong>${escapeHtml(order.customer_name || 'Walk-in')}</strong></div>
                <div style="margin-top:4px;"><span class="badge ${orderStatusClass(order.status)}">${escapeHtml(order.status_label)}</span>${Number(order.refunded_total) > 0 ? ` <span class="order-refund-note" style="display:inline-block;margin-top:0;">${money(order.refunded_total)} refunded</span>` : ''}</div>
            </div>
            <div class="table-wrap">
                <table class="orders-detail-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="center">Purchased</th>
                            <th class="center">Refundable</th>
                            <th class="right">Price</th>
                            <th class="right">Line Total</th>
                            <th>Refund Qty</th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>
            <button type="button" class="btn btn-primary btn-block" id="processRefundBtn" style="margin-top:16px;">Refund Selected Items</button>
        `;

        document.getElementById('processRefundBtn').addEventListener('click', processRefund);
    }

    async function processRefund() {
        if (!ordersState.selected) return;
        const items = [];
        document.querySelectorAll('.order-refund-qty').forEach((input) => {
            const qty = Number(input.value) || 0;
            if (qty > 0) {
                items.push({ sale_item_id: Number(input.dataset.saleItem), quantity: qty });
            }
        });

        if (!items.length) {
            Swal.fire({ icon: 'warning', title: 'Select at least one item to refund.' });
            return;
        }

        let invalid = false;
        document.querySelectorAll('.order-refund-qty').forEach((input) => {
            const qty = Number(input.value) || 0;
            if (qty > 0 && input.dataset.weight !== '1' && Math.abs(qty - Math.round(qty)) > 0.000001) {
                invalid = true;
            }
        });

        if (invalid) {
            Swal.fire({ icon: 'warning', title: 'Whole numbers only', text: 'Non-kilogram items must be refunded in whole units.' });
            return;
        }

        try {
            const response = await fetch('{{ route('orders.refund') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ sale_id: ordersState.selected.id, items: items }),
            });
            const data = await response.json();

            if (!response.ok) {
                Swal.fire({ icon: 'error', title: 'Refund failed', text: data.message || 'Unable to process refund.' });
                return;
            }

            Swal.fire({ icon: 'success', title: 'Refund processed', text: '₱' + Number(data.refund_total).toFixed(2) + ' refunded.' });
            await loadOrders();
            const updated = ordersState.orders.find((order) => Number(order.id) === Number(ordersState.selected.id));
            if (updated) selectOrder(updated.id);
            else orderDetailBody.innerHTML = '<div class="empty-state">Select an order to view details.</div>';
        } catch (error) {
            Swal.fire({ icon: 'error', title: 'Refund failed', text: 'Unable to process refund.' });
        }
    }

    // Event delegation for view/refund buttons.
    ordersTableBody.addEventListener('click', (event) => {
        const button = event.target.closest('[data-view-order]');
        if (button) selectOrder(Number(button.dataset.viewOrder));
    });

    let ordersSearchTimer = null;
    const odooSearchInput = document.getElementById('ordersSearch');

    function getOrdersSearchValue() {
        // odoo-search may store committed tags in a hidden input; fall back to the visible input.
        const hidden = document.querySelector('#ordersSearch')?.closest('[data-odoo-search]')?.querySelector('[data-search-value]');
        if (hidden && hidden.value.trim() !== '') return hidden.value.trim();
        return ordersSearch.value.trim();
    }

    odooSearchInput.addEventListener('input', () => {
        clearTimeout(ordersSearchTimer);
        ordersSearchTimer = setTimeout(() => {
            ordersState.search = getOrdersSearchValue();
            ordersState.page = 1;
            loadOrders();
        }, 250);
    });

    // Also react to odoo-search commit (Enter/blur) by polling the hidden value.
    const odooWrapper = odooSearchInput.closest('[data-odoo-search]');
    if (odooWrapper) {
        const hidden = odooWrapper.querySelector('[data-search-value]');
        if (hidden) {
            hidden.addEventListener('change', () => {
                ordersState.search = hidden.value.trim();
                ordersState.page = 1;
                loadOrders();
            });
        }
    }

    ordersStatus.addEventListener('change', () => {
        ordersState.status = ordersStatus.value;
        ordersState.page = 1;
        loadOrders();
    });

    ordersFrom.addEventListener('change', () => {
        ordersState.from = ordersFrom.value;
        ordersState.page = 1;
        loadOrders();
    });

    ordersTo.addEventListener('change', () => {
        ordersState.to = ordersTo.value;
        ordersState.page = 1;
        loadOrders();
    });

    ordersTodayPill.addEventListener('click', () => {
        ordersState.today = !ordersState.today;
        ordersTodayPill.classList.toggle('is-active', ordersState.today);
        ordersState.page = 1;
        loadOrders();
    });

    ordersPrev.addEventListener('click', () => {
        if (ordersState.page > 1) {
            ordersState.page--;
            loadOrders();
        }
    });

    ordersNext.addEventListener('click', () => {
        if (ordersState.page < 9999) {
            ordersState.page++;
            loadOrders();
        }
    });

    loadOrders();
</script>
@endpush