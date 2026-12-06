@extends('layouts.app')

@section('title', 'Physical Inventory')
@section('heading', 'Physical Inventory')
@section('subheading', 'Count products on hand and reconcile system stock')

@section('content')
    <div class="card physical-card">
        <div class="card-header physical-card-header">
            <div>
                <h2>Physical inventory</h2>
                <p>Enter the counted quantity for each product, then apply the counts to update stock.</p>
            </div>
            <div class="physical-head-actions">
                <span class="physical-draft-pill" id="draftPill" hidden>
                    <span class="physical-dot"></span>
                    <strong id="draftPillCount">0</strong>&nbsp;counts pending
                </span>
                <button type="button" class="btn btn-outline" id="newCountBtn" title="Start a new count">
                    <x-icon name="plus" /> New
                </button>
                <button type="button" class="btn btn-primary" id="applyAllBtn" disabled title="Apply every entered count">
                    <x-icon name="check" /> Apply all
                    <span class="physical-btn-count" id="applyAllCount" hidden>0</span>
                </button>
            </div>
        </div>

        <div class="card-body physical-toolbar">
            <form method="GET" action="{{ route('inventory.physical.index') }}" class="filter-bar physical-filter" data-live-search>
                <div class="form-group" style="flex:1;">
                    <label for="q">Search products</label>
                    <x-odoo-search id="q" name="q" :value="$search" placeholder="Search by name, internal reference or unit" :submit-on-clear="true" />
                </div>
                <div class="physical-legend" aria-hidden="true">
                    <span><i class="legend-dot legend-shortage"></i> Shortage</span>
                    <span><i class="legend-dot legend-surplus"></i> Surplus</span>
                    <span><i class="legend-dot legend-match"></i> Match</span>
                </div>
            </form>
        </div>

        <div class="table-wrap">
            <table class="physical-table" id="physicalTable">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Last Count Date</th>
                        <th class="right">On Hand</th>
                        <th class="counted-col">Counted</th>
                        <th class="right">Difference</th>
                        <th>Unit of Measure</th>
                        <th class="right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr data-physical-row data-id="{{ $product->id }}" data-on-hand="{{ $product->stock }}">
                            <td>
                                <div class="physical-product">
                                    <span class="physical-sku">{{ $product->internal_reference }}</span>
                                    <strong>{{ $product->name }}</strong>
                                </div>
                            </td>
                            <td data-cell="last-count">
                                <span class="physical-date-main {{ $product->last_counted_at ? '' : 'is-muted' }}" data-last-count-label>
                                    {{ $product->last_counted_at?->format('M d, Y') ?? 'Never' }}
                                </span>
                                <span class="physical-date-time" data-last-count-time>
                                    {{ $product->last_counted_at?->format('h:i A') }}
                                </span>
                            </td>
                            <td class="right">
                                <strong class="physical-on-hand" data-on-hand-text>{{ $product->stock }}</strong>
                            </td>
                            <td class="counted-col">
                                <input
                                    type="text"
                                    class="count-input"
                                    data-count-input
                                    inputmode="decimal"
                                    maxlength="9"
                                    autocomplete="off"
                                    placeholder="&mdash;"
                                    aria-label="Counted quantity for {{ $product->name }}"
                                >
                            </td>
                            <td class="right">
                                <span class="diff-pill is-empty" data-diff>&mdash;</span>
                            </td>
                            <td><span class="physical-uom">{{ $product->unit_type }}</span></td>
                            <td>
                                <div class="row-actions">
                                    <button type="button" class="btn btn-primary btn-sm" data-action="apply" hidden>Apply</button>
                                    <button type="button" class="btn btn-outline btn-sm" data-action="clear" hidden>Clear</button>
                                    <button type="button" class="btn btn-outline btn-sm" data-action="history">
                                        <x-icon name="history" size="13" /> History
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-state">No products match your search.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="physical-footer">
            {{ $products->render() }}
        </div>
    </div>

    <div class="physical-modal" id="historyModal" aria-hidden="true">
        <div class="physical-modal-card" role="dialog" aria-modal="true" aria-labelledby="historyTitle">
            <div class="physical-modal-head">
                <div>
                    <h3 id="historyTitle">Stock history</h3>
                    <p id="historySubtitle">Past stock movements for this product</p>
                </div>
                <button type="button" class="panel-close" id="closeHistory" aria-label="Close stock history">
                    <x-icon name="close" size="18" />
                </button>
            </div>
            <div class="physical-modal-summary">
                <div><span>On hand</span><strong id="historyOnHand">&mdash;</strong></div>
                <div><span>Last count</span><strong id="historyLastCount">&mdash;</strong></div>
                <div><span>Unit</span><strong id="historyUnit">&mdash;</strong></div>
            </div>
            <div class="physical-modal-body" id="historyBody">
                <div class="physical-empty">Choose History on a product row to view its movements.</div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        const applyUrl = '{{ route('inventory.physical.apply', ['product' => '__ID__']) }}';
        const applyAllUrl = '{{ route('inventory.physical.apply-all') }}';
        const historyUrl = '{{ route('inventory.physical.history', ['product' => '__ID__']) }}';
        const storageKey = 'hifive.physicalInventory.counts.v1.{{ auth()->id() }}';
        const sessionTtl = 12 * 60 * 60 * 1000;

        const table = document.getElementById('physicalTable');
        const applyAllBtn = document.getElementById('applyAllBtn');
        const applyAllCount = document.getElementById('applyAllCount');
        const draftPill = document.getElementById('draftPill');
        const draftPillCount = document.getElementById('draftPillCount');
        const historyModal = document.getElementById('historyModal');
        const historyBody = document.getElementById('historyBody');

        function formatQty(value) {
            return Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
        }

        function isValidQuantity(value) {
            return Number.isFinite(value) && value >= 0 && Math.abs(value * 100 - Math.round(value * 100)) < 1e-9;
        }

        function normalizeCountValue(raw) {
            const trimmed = String(raw ?? '').trim();
            if (trimmed === '') return '';

            let cleaned = trimmed.replace(/[^\d.]/g, '');
            const dotIndex = cleaned.indexOf('.');
            if (dotIndex !== -1) {
                cleaned = cleaned.slice(0, dotIndex + 1) + cleaned.slice(dotIndex + 1).replace(/\./g, '');
            }

            let [whole = '', decimals = ''] = cleaned.split('.');
            whole = whole.replace(/^0+(?=\d)/, '').slice(0, 6);
            decimals = decimals.slice(0, 2);

            return cleaned.includes('.') ? whole + '.' + decimals : whole;
        }

        function isCountInputDraftValid(raw) {
            if (raw === '') return true;
            // Allow typing like "1", "1.", ".5" or "123456.99" without breaking
            return /^\d{0,6}(\.\d{0,2})?$/.test(raw);
        }

        function freshSession() {
            return { startedAt: new Date().toISOString(), counts: {} };
        }

        function readSession() {
            try {
                const raw = JSON.parse(localStorage.getItem(storageKey) || 'null');
                if (!raw || typeof raw !== 'object' || !raw.counts || !raw.startedAt) {
                    return freshSession();
                }

                if (Date.now() - new Date(raw.startedAt).getTime() > sessionTtl) {
                    return freshSession();
                }

                return raw;
            } catch (error) {
                return freshSession();
            }
        }

        let session = readSession();

        function saveSession() {
            try {
                localStorage.setItem(storageKey, JSON.stringify(session));
            } catch (error) {
                // Storage can be unavailable in private browsing; the table still works for this page.
            }
        }

        function draftCount() {
            return Object.keys(session.counts).length;
        }

        function rows() {
            return Array.from(table.querySelectorAll('[data-physical-row]'));
        }

        function rowFor(button) {
            return button.closest('[data-physical-row]');
        }

        function updateDraftUi() {
            const count = draftCount();
            applyAllBtn.disabled = count === 0;
            applyAllCount.textContent = count;
            applyAllCount.hidden = count === 0;
            draftPill.hidden = count === 0;
            draftPillCount.textContent = count;
        }

        function updateDiff(row, counted) {
            const diff = row.querySelector('[data-diff]');
            const apply = row.querySelector('[data-action="apply"]');
            const clear = row.querySelector('[data-action="clear"]');

            row.classList.toggle('is-counted', counted !== null && !Number.isNaN(counted));

            if (counted === null || Number.isNaN(counted)) {
                diff.textContent = '—';
                diff.className = 'diff-pill is-empty';
                if (apply) apply.hidden = true;
                if (clear) clear.hidden = true;

                return;
            }

            const delta = Number((counted - Number(row.dataset.onHand)).toFixed(2));
            diff.textContent = delta > 0 ? '+' + formatQty(delta) : formatQty(delta);
            diff.className = 'diff-pill ' + (delta > 0 ? 'is-positive' : delta < 0 ? 'is-negative' : 'is-zero');

            if (apply) apply.hidden = false;
            if (clear) clear.hidden = false;
        }

        function applyProductToRow(row, product) {
            row.dataset.onHand = product.on_hand;
            row.querySelector('[data-on-hand-text]').textContent = formatQty(product.on_hand);

            const label = row.querySelector('[data-last-count-label]');
            const time = row.querySelector('[data-last-count-time]');
            label.textContent = product.last_counted_label || 'Never';
            label.classList.toggle('is-muted', !product.last_counted_at);
            time.textContent = product.last_counted_time_only || '';
        }

        function clearRow(row) {
            const id = Number(row.dataset.id);
            const input = row.querySelector('[data-count-input]');

            input.value = '';
            delete session.counts[id];
            saveSession();
            updateDiff(row, null);
            updateDraftUi();
            input.focus();
        }

        function showRequestError(data, fallback) {
            const errors = data && data.errors ? Object.values(data.errors).flat() : [];
            Swal.fire({
                icon: 'error',
                title: fallback,
                text: errors[0] || (data && data.message) || 'Please try again.',
            });
        }

        async function applyRow(row, button) {
            const id = Number(row.dataset.id);
            const input = row.querySelector('[data-count-input]');
            const counted = Number(input.value);

            if (input.value.trim() === '' || !isValidQuantity(counted)) {
                Swal.fire({ icon: 'error', title: 'Enter a valid count', text: 'Counted quantity must be between 0 and 999,999.99 with up to two decimal places.' });

                return;
            }

            button.disabled = true;

            try {
                const response = await fetch(applyUrl.replace('__ID__', id), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ counted }),
                });
                const data = await response.json().catch(() => ({}));

                if (!response.ok) {
                    showRequestError(data, 'Could not apply the count');

                    return;
                }

                applyProductToRow(row, data.product);
                input.value = '';
                delete session.counts[id];
                saveSession();
                updateDiff(row, null);
                updateDraftUi();
                swalToast.fire({ icon: 'success', title: data.message || 'Count applied' });
            } catch (error) {
                Swal.fire({ icon: 'error', title: 'Could not apply the count', text: 'Check your connection and try again.' });
            } finally {
                button.disabled = false;
            }
        }

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, function (char) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char];
            });
        }

        function historyRow(movement) {
            const delta = Number(movement.quantity_delta);
            const changeClass = delta > 0 ? 'is-positive' : delta < 0 ? 'is-negative' : 'is-zero';
            const changeText = delta > 0 ? '+' + formatQty(delta) : formatQty(delta);
            const reference = [movement.reference, movement.user].filter(Boolean).map(escapeHtml).join(' · ');

            return `
                <tr>
                    <td>
                        <span class="history-date">${escapeHtml(movement.created_at_label)}</span>
                        ${reference ? `<small class="history-reference">${reference}</small>` : ''}
                    </td>
                    <td><span class="badge badge-${escapeHtml(movement.type_tone)}">${escapeHtml(movement.type_label)}</span></td>
                    <td class="right"><span class="history-change ${changeClass}">${escapeHtml(changeText)}</span></td>
                    <td class="right history-on-hand">${escapeHtml(formatQty(movement.stock_before))} &rarr; <strong>${escapeHtml(formatQty(movement.stock_after))}</strong></td>
                </tr>
            `;
        }

        function closeHistory() {
            historyModal.classList.remove('show');
            historyModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('physical-modal-open');
        }

        async function openHistory(row) {
            const id = Number(row.dataset.id);

            historyModal.classList.add('show');
            historyModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('physical-modal-open');
            historyBody.innerHTML = '<div class="physical-empty">Loading stock history&hellip;</div>';

            try {
                const response = await fetch(historyUrl.replace('__ID__', id), {
                    headers: { 'Accept': 'application/json' },
                });
                const data = await response.json().catch(() => ({}));

                if (!response.ok) {
                    throw new Error('History request failed');
                }

                const product = data.product;
                document.getElementById('historyTitle').textContent = product.name;
                document.getElementById('historySubtitle').textContent = product.sku + ' · stock movement ledger';
                document.getElementById('historyOnHand').textContent = formatQty(product.on_hand);
                document.getElementById('historyLastCount').textContent = product.last_counted_label || 'Never';
                document.getElementById('historyUnit').textContent = product.unit_type;

                if (!data.movements.length) {
                    historyBody.innerHTML = '<div class="physical-empty">No stock movements have been recorded for this product yet.</div>';

                    return;
                }

                historyBody.innerHTML = `
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Type</th>
                                <th class="right">Change</th>
                                <th class="right">On hand</th>
                            </tr>
                        </thead>
                        <tbody>${data.movements.map(historyRow).join('')}</tbody>
                    </table>
                `;
            } catch (error) {
                historyBody.innerHTML = '<div class="physical-empty">Could not load the stock history. Please try again.</div>';
            }
        }

        table.addEventListener('click', function (event) {
            const button = event.target.closest('[data-action]');
            if (!button) return;

            const row = rowFor(button);
            if (!row) return;

            if (button.dataset.action === 'clear') clearRow(row);
            if (button.dataset.action === 'apply') applyRow(row, button);
            if (button.dataset.action === 'history') openHistory(row);
        });

        table.addEventListener('input', function (event) {
            const input = event.target.closest('[data-count-input]');
            if (!input) return;

            const row = rowFor(input);
            const id = Number(row.dataset.id);

            const normalized = normalizeCountValue(input.value);
            if (normalized !== input.value) {
                input.value = normalized;
            }

            const raw = input.value.trim();

            if (raw === '') {
                delete session.counts[id];
                saveSession();
                updateDiff(row, null);
                updateDraftUi();

                return;
            }

            if (!isCountInputDraftValid(raw)) {
                // Do not clear a draft the user is typing; just ignore invalid in-progress chars
                return;
            }

            const counted = Number(raw);
            if (!isValidQuantity(counted)) {
                delete session.counts[id];
                saveSession();
                updateDiff(row, null);
                updateDraftUi();

                return;
            }

            session.counts[id] = counted;
            saveSession();
            updateDiff(row, counted);
            updateDraftUi();
        });

        applyAllBtn.addEventListener('click', async function () {
            const counts = Object.keys(session.counts).map(function (id) {
                return { product_id: Number(id), counted: Number(session.counts[id]) };
            });

            if (!counts.length) return;

            const confirmation = await Swal.fire({
                icon: 'question',
                title: 'Apply all counts?',
                html: `Apply <strong>${counts.length}</strong> entered count${counts.length === 1 ? '' : 's'} and update system stock to match?`,
                showCancelButton: true,
                confirmButtonColor: '#7c3aed',
                confirmButtonText: 'Apply all',
            });

            if (!confirmation.isConfirmed) return;

            applyAllBtn.disabled = true;

            try {
                const response = await fetch(applyAllUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ counts: counts }),
                });
                const data = await response.json().catch(() => ({}));

                if (!response.ok) {
                    showRequestError(data, 'Could not apply the counts');
                    updateDraftUi();

                    return;
                }

                session = freshSession();
                saveSession();
                swalToast.fire({ icon: 'success', title: data.message || 'Counts applied' });
                setTimeout(function () { window.location.reload(); }, 700);
            } catch (error) {
                Swal.fire({ icon: 'error', title: 'Could not apply the counts', text: 'Check your connection and try again.' });
                updateDraftUi();
            }
        });

        document.getElementById('newCountBtn').addEventListener('click', async function () {
            if (draftCount() > 0) {
                const confirmation = await Swal.fire({
                    icon: 'warning',
                    title: 'Start a new count?',
                    text: 'This clears all counted quantities that have not been applied yet.',
                    showCancelButton: true,
                    confirmButtonColor: '#7c3aed',
                    confirmButtonText: 'Start new count',
                });

                if (!confirmation.isConfirmed) return;
            }

            session = freshSession();
            saveSession();
            rows().forEach(function (row) {
                row.querySelector('[data-count-input]').value = '';
                updateDiff(row, null);
            });
            updateDraftUi();
            swalToast.fire({ icon: 'success', title: 'New count ready' });
        });

        document.getElementById('closeHistory').addEventListener('click', closeHistory);
        historyModal.addEventListener('click', function (event) {
            if (event.target === historyModal) closeHistory();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && historyModal.classList.contains('show')) closeHistory();
        });

        rows().forEach(function (row) {
            const counted = session.counts[row.dataset.id];
            if (counted === undefined) return;

            row.querySelector('[data-count-input]').value = counted;
            updateDiff(row, Number(counted));
        });

        updateDraftUi();
    });
</script>
@endpush
