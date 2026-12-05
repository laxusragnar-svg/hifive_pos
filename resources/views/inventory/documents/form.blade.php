@extends('layouts.app')

@php
    $isReceipt = $type === \App\Models\InventoryDocument::TYPE_RECEIPT;
    $title = $isReceipt ? 'Inventory Receipt' : 'Inventory Delivery (OUT)';
    $partnerFieldLabel = $isReceipt ? 'Receive From' : 'Delivery Address / Customer';
    $partnerPlaceholder = $isReceipt
        ? 'Search or create a supplier'
        : 'Search or create a customer';
    $partnerHint = $isReceipt
        ? 'Pick an existing supplier or type a new name; new vendors are saved for future receipts.'
        : 'Pick an existing customer or type a new name; new customers are saved for future deliveries.';
    $statusOrder = ['draft' => 0, 'ready' => 1, 'done' => 2];
    $currentStep = $statusOrder[$document->status] ?? -1;
    $itemRows = $document->items;
@endphp

@section('title', $isNew ? 'New '.$title : $document->reference)
@section('heading', $title)
@section('subheading', $isReceipt
    ? 'Record incoming stock from suppliers and update inventory on validation'
    : 'Record outgoing stock to customers and deduct inventory on validation')

@section('content')
    <div class="card doc-card">
        <div class="card-header doc-card-header">
            <div class="doc-title-wrap">
                <a href="{{ $indexUrl }}" class="doc-back">
                    <x-icon name="chevron-left" size="14" /> {{ $isReceipt ? 'Receipts' : 'Deliveries' }}
                </a>
                <h2>{{ $isNew ? 'New '.$title : $document->reference }}</h2>
                <p>
                    @if ($isNew)
                        {{ $isReceipt ? 'Draft a receipt for goods arriving from a supplier.' : 'Draft a delivery order for goods leaving inventory.' }}
                    @else
                        Created {{ $document->created_at?->format('M d, Y h:i A') }}
                    @endif
                </p>
            </div>
            <div class="doc-header-actions">
                <span class="badge badge-{{ $document->status_tone }}">{{ $document->status_label }}</span>
                @if ($document->validated_at)
                    <span class="doc-validated">Validated {{ $document->validated_at->format('M d, Y h:i A') }}</span>
                @endif
            </div>
        </div>

        <div class="doc-status-wrap">
            <div class="doc-statusbar" aria-label="Document status">
                @foreach (['draft' => 'Draft', 'ready' => 'Ready', 'done' => 'Done'] as $step => $label)
                    @php
                        $stepIndex = $statusOrder[$step];
                        $stateClass = $currentStep === -1
                            ? 'is-muted'
                            : ($stepIndex < $currentStep ? 'is-done' : ($stepIndex === $currentStep ? 'is-active' : ''));
                    @endphp
                    <div class="doc-status-step {{ $stateClass }}">
                        <span class="doc-step-index">
                            @if ($stepIndex < $currentStep && $currentStep !== -1)
                                <x-icon name="check" size="12" />
                            @else
                                {{ $stepIndex + 1 }}
                            @endif
                        </span>
                        <span>{{ $label }}</span>
                    </div>
                @endforeach
            </div>
            @if ($document->status === \App\Models\InventoryDocument::STATUS_CANCELLED)
                <span class="badge badge-danger">Cancelled</span>
            @endif
        </div>

        <form method="POST" action="{{ $actionUrl }}" id="documentForm" novalidate>
            @csrf
            @if ($method === 'PUT')
                @method('PUT')
            @endif

            <div class="card-body doc-header-fields">
                <div class="doc-fields">
                    <div class="form-group doc-field-wide">
                        <label for="partner_name">{{ $partnerFieldLabel }}</label>
                        @if ($readOnly)
                            <div class="doc-readonly">{{ $document->partner_name }}</div>
                        @else
                            <input
                                id="partner_name"
                                name="partner_name"
                                class="input"
                                type="text"
                                list="partnerOptions"
                                value="{{ old('partner_name', $document->partner_name) }}"
                                placeholder="{{ $partnerPlaceholder }}"
                                autocomplete="off"
                                maxlength="150"
                                required
                            >
                            <datalist id="partnerOptions">
                                @foreach ($partnerOptions as $option)
                                    <option value="{{ $option }}"></option>
                                @endforeach
                            </datalist>
                            <small class="doc-hint">{{ $partnerHint }}</small>
                        @endif
                    </div>

                    <div class="form-group">
                        <label for="operation_type">Operation Type</label>
                        @if ($readOnly)
                            <div class="doc-readonly">{{ $document->operation_type }}</div>
                        @else
                            <select id="operation_type" name="operation_type" class="input" required>
                                @foreach ($operationTypes as $option)
                                    <option value="{{ $option }}" @selected(old('operation_type', $document->operation_type) === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>

                    <div class="form-group">
                        <label for="scheduled_date">Scheduled Date</label>
                        @if ($readOnly)
                            <div class="doc-readonly">{{ $document->scheduled_date?->format('M d, Y') }}</div>
                        @else
                            <input
                                id="scheduled_date"
                                name="scheduled_date"
                                class="input"
                                type="date"
                                value="{{ old('scheduled_date', $document->scheduled_date?->toDateString() ?? today()->toDateString()) }}"
                                required
                            >
                        @endif
                    </div>

                    <div class="form-group">
                        <label for="source_document">Source Document</label>
                        @if ($readOnly)
                            <div class="doc-readonly">{{ $document->source_document ?: '—' }}</div>
                        @else
                            <input
                                id="source_document"
                                name="source_document"
                                class="input"
                                type="text"
                                value="{{ old('source_document', $document->source_document) }}"
                                placeholder="PO number, delivery note, etc."
                                maxlength="120"
                            >
                        @endif
                    </div>
                </div>
            </div>

            <div class="doc-operations">
                <div class="doc-operations-head">
                    <div>
                        <h3>Operations</h3>
                        <p>{{ $isReceipt ? 'Products and quantities being received.' : 'Products and quantities being delivered.' }}</p>
                    </div>
                    <span class="doc-operations-count">{{ $itemRows->count() }} line{{ $itemRows->count() === 1 ? '' : 's' }}</span>
                </div>

                <div class="table-wrap">
                    <table class="doc-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Description</th>
                                <th class="right">Demand</th>
                                <th>Unit of Measure</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="documentItems">
                            @forelse ($itemRows as $index => $item)
                                @include('inventory.documents._line', [
                                    'item' => $item,
                                    'index' => $index,
                                    'readOnly' => $readOnly,
                                ])
                            @empty
                                @if (! $readOnly)
                                    @include('inventory.documents._line', [
                                        'item' => null,
                                        'index' => 0,
                                        'readOnly' => false,
                                    ])
                                @endif
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="doc-operations-footer">
                    @if (! $readOnly)
                        <button type="button" class="btn btn-outline btn-sm" id="addDocumentItem">
                            <x-icon name="plus" /> Add a Product
                        </button>
                    @endif
                    <span class="doc-total">Total demand: <strong id="documentTotal">0</strong></span>
                </div>
            </div>

            <div class="doc-actions">
                <a href="{{ $indexUrl }}" class="btn btn-outline">
                    <x-icon name="chevron-left" size="14" /> Back to {{ $isReceipt ? 'receipts' : 'deliveries' }}
                </a>

                @if ($readOnly)
                    <span class="doc-readonly-note">
                        This document is {{ $document->status_label }} and can no longer be changed.
                    </span>
                @else
                    <span class="doc-actions-spacer"></span>
                    @if ($document->status === \App\Models\InventoryDocument::STATUS_DRAFT || $document->status === \App\Models\InventoryDocument::STATUS_READY)
                        <button type="submit" name="action" value="save" class="btn btn-outline" data-doc-action="save">
                            <x-icon name="save" /> Save
                        </button>
                    @endif
                    @if ($document->status === \App\Models\InventoryDocument::STATUS_DRAFT)
                        <button type="submit" name="action" value="ready" class="btn btn-dark" data-doc-action="ready">
                            <x-icon name="check" /> Mark as To Do
                        </button>
                    @endif
                    <button type="submit" name="action" value="validate" class="btn btn-primary" data-doc-action="validate">
                        <x-icon name="check" /> Validate
                    </button>
                    <button type="submit" name="action" value="cancel" class="btn btn-danger" data-doc-action="cancel">
                        <x-icon name="close" /> Cancel
                    </button>
                @endif
            </div>
        </form>
    </div>
@endsection

@if (! $readOnly)
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const form = document.getElementById('documentForm');
                const tbody = document.getElementById('documentItems');
                const addButton = document.getElementById('addDocumentItem');
                const totalLabel = document.getElementById('documentTotal');
                const countLabel = document.querySelector('.doc-operations-count');
                const products = @json($products);
                const documentType = @json($type);
                let nextIndex = {{ $itemRows->count() ?: 1 }};
                let activePicker = null;
                let highlighted = -1;

                const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
                })[char]);

                const formatQty = (value) => Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });

                function findProduct(id) {
                    return products.find((product) => Number(product.id) === Number(id));
                }

                function stockHint(row) {
                    const product = findProduct(row.querySelector('[data-product-id]')?.value);
                    const hint = row.querySelector('[data-product-stock]');
                    if (!hint) return;
                    if (!product) {
                        hint.textContent = '';
                        hint.classList.remove('is-short');
                        return;
                    }
                    const demand = Number(row.querySelector('[data-demand]')?.value) || 0;
                    const short = documentType === 'delivery' && demand > product.stock;
                    hint.textContent = 'On hand: ' + formatQty(product.stock) + (short ? ' — not enough stock' : '');
                    hint.classList.toggle('is-short', short);
                }

                function updateTotal() {
                    let total = 0;
                    tbody.querySelectorAll('[data-demand]').forEach((input) => {
                        total += Number(input.value) || 0;
                    });
                    totalLabel.textContent = formatQty(Math.round(total * 100) / 100);
                }

                function updateLineCount() {
                    if (!countLabel) return;
                    const count = tbody.querySelectorAll('[data-document-row]').length;
                    countLabel.textContent = count + ' line' + (count === 1 ? '' : 's');
                }

                function closePicker() {
                    if (!activePicker) return;
                    activePicker.classList.remove('is-open');
                    activePicker = null;
                    highlighted = -1;
                }

                function renderPicker(picker, query) {
                    const menu = picker.querySelector('[data-product-menu]');
                    const term = String(query || '').trim().toLowerCase();
                    const matches = products.filter((product) => {
                        if (!term) return true;
                        return [product.name, product.internal_reference, product.unit_type]
                            .some((value) => String(value || '').toLowerCase().includes(term));
                    }).slice(0, 8);

                    highlighted = -1;

                    if (!matches.length) {
                        menu.innerHTML = '<div class="product-picker-empty">No products found.</div>';
                    } else {
                        menu.innerHTML = matches.map((product) => `
                            <button type="button" class="product-picker-option" data-pick-product="${product.id}">
                                <span>
                                    <strong>${escapeHtml(product.name)}</strong>
                                    <small>${escapeHtml(product.internal_reference)} &middot; ${escapeHtml(product.unit_type || 'unit')}</small>
                                </span>
                                <span class="doc-option-stock">On hand: ${escapeHtml(formatQty(product.stock))}</span>
                            </button>
                        `).join('');
                    }

                    menu.scrollTop = 0;
                }

                function positionPicker(picker) {
                    const input = picker.querySelector('[data-product-search]');
                    const menu = picker.querySelector('[data-product-menu]');
                    if (!input || !menu) return;
                    const rect = input.getBoundingClientRect();
                    menu.style.top = (rect.bottom + 4) + 'px';
                    menu.style.left = rect.left + 'px';
                    menu.style.width = rect.width + 'px';
                }

                function openPicker(picker, query) {
                    if (activePicker && activePicker !== picker) closePicker();
                    activePicker = picker;
                    picker.classList.add('is-open');
                    positionPicker(picker);
                    renderPicker(picker, query);
                }

                function selectProduct(row, product) {
                    row.querySelector('[data-product-id]').value = product.id;
                    row.querySelector('[data-product-search]').value = product.name;
                    row.querySelector('[data-unit]').value = product.unit_type || '';
                    const description = row.querySelector('[data-description]');
                    if (description) description.value = product.description || product.name;
                    closePicker();
                    stockHint(row);
                    updateTotal();
                }

                tbody.addEventListener('focusin', (event) => {
                    const input = event.target.closest('[data-product-search]');
                    if (!input) return;
                    openPicker(input.closest('[data-product-picker]'), input.value === input.defaultValue ? '' : input.value);
                });

                tbody.addEventListener('input', (event) => {
                    if (event.target.matches('[data-product-search]')) {
                        const picker = event.target.closest('[data-product-picker]');
                        const row = event.target.closest('[data-document-row]');
                        row.querySelector('[data-product-id]').value = '';
                        row.querySelector('[data-unit]').value = '';
                        stockHint(row);
                        openPicker(picker, event.target.value);
                        return;
                    }

                    if (event.target.matches('[data-demand]')) {
                        stockHint(event.target.closest('[data-document-row]'));
                        updateTotal();
                    }
                });

                tbody.addEventListener('keydown', (event) => {
                    if (!activePicker || !event.target.matches('[data-product-search]')) return;

                    const options = [...activePicker.querySelectorAll('[data-pick-product]')];

                    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        if (!options.length) return;
                        highlighted = event.key === 'ArrowDown'
                            ? (highlighted + 1) % options.length
                            : (highlighted - 1 + options.length) % options.length;
                        options.forEach((option, index) => option.classList.toggle('is-highlighted', index === highlighted));
                        options[highlighted].scrollIntoView({ block: 'nearest' });
                    }

                    if (event.key === 'Enter' && highlighted >= 0) {
                        event.preventDefault();
                        options[highlighted].click();
                    }

                    if (event.key === 'Escape') {
                        event.preventDefault();
                        closePicker();
                    }
                });

                tbody.addEventListener('click', (event) => {
                    const option = event.target.closest('[data-pick-product]');
                    if (option) {
                        const product = findProduct(option.dataset.pickProduct);
                        if (product) selectProduct(option.closest('[data-document-row]'), product);
                        return;
                    }

                    const remove = event.target.closest('[data-remove-row]');
                    if (remove) {
                        remove.closest('[data-document-row]').remove();
                        updateLineCount();
                        if (!tbody.querySelector('[data-document-row]')) addRow();
                        updateTotal();
                    }
                });

                tbody.addEventListener('focusout', (event) => {
                    if (!event.target.matches('[data-product-search]')) return;
                    setTimeout(closePicker, 160);
                });

                function rowHtml(index) {
                    return `
                        <tr data-document-row>
                            <td class="doc-product-cell">
                                <div class="product-picker" data-product-picker>
                                    <input type="text" class="input product-picker-input" data-product-search placeholder="Search by SKU or name" autocomplete="off">
                                    <input type="hidden" name="items[${index}][product_id]" data-product-id value="">
                                    <div class="product-picker-menu" data-product-menu></div>
                                </div>
                                <small class="doc-stock" data-product-stock></small>
                            </td>
                            <td>
                                <input type="text" class="input" data-description name="items[${index}][description]" placeholder="Description" maxlength="255">
                            </td>
                            <td class="right">
                                <input type="number" class="input doc-demand" name="items[${index}][demand]" min="0.01" step="0.01" placeholder="0" data-demand required>
                            </td>
                            <td>
                                <input type="text" class="input doc-unit" name="items[${index}][unit_type]" value="" data-unit readonly>
                            </td>
                            <td class="right">
                                <button type="button" class="btn btn-danger btn-sm" data-remove-row aria-label="Remove product">
                                    <x-icon name="trash" size="13" />
                                </button>
                            </td>
                        </tr>
                    `;
                }

                function addRow() {
                    tbody.insertAdjacentHTML('beforeend', rowHtml(nextIndex++));
                    const row = tbody.lastElementChild;
                    row.querySelector('[data-product-search]').focus();
                    updateLineCount();
                }

                if (addButton) {
                    addButton.addEventListener('click', addRow);
                }

                form.addEventListener('submit', (event) => {
                    if (form.dataset.confirmed === '1') {
                        delete form.dataset.confirmed;
                        return;
                    }

                    const action = event.submitter?.value || 'save';

                    if (action === 'validate' || action === 'cancel') {
                        event.preventDefault();

                        const rows = [...tbody.querySelectorAll('[data-document-row]')];
                        if (action === 'validate') {
                            const invalid = rows.find((row) => {
                                const productId = row.querySelector('[data-product-id]')?.value;
                                const demand = Number(row.querySelector('[data-demand]')?.value);
                                return !productId || !Number.isFinite(demand) || demand <= 0;
                            });

                            if (invalid) {
                                Swal.fire({
                                    icon: 'warning',
                                    title: 'Complete every operation line',
                                    text: 'Choose a product and enter a demand quantity greater than zero for each row.',
                                });
                                return;
                            }
                        }

                        const validating = action === 'validate';
                        Swal.fire({
                            icon: validating ? 'question' : 'warning',
                            title: validating
                                ? (documentType === 'receipt' ? 'Validate this receipt?' : 'Validate this delivery?')
                                : 'Cancel this document?',
                            text: validating
                                ? (documentType === 'receipt'
                                    ? 'Received quantities will be added to stock immediately.'
                                    : 'Delivered quantities will be deducted from stock immediately.')
                                : 'The document will be marked as cancelled.',
                            showCancelButton: true,
                            confirmButtonText: validating ? 'Yes, validate' : 'Yes, cancel',
                            confirmButtonColor: validating ? '#7c3aed' : '#dc2626',
                        }).then((result) => {
                            if (!result.isConfirmed) return;
                            form.dataset.confirmed = '1';
                            form.requestSubmit(event.submitter);
                        });
                    }
                });

                tbody.querySelectorAll('[data-document-row]').forEach(stockHint);
                updateLineCount();
                updateTotal();
            });
        </script>
    @endpush
@endif
