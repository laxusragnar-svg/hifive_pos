@extends('layouts.app')

@section('title', 'Inventory')
@section('heading', 'Inventory')
@section('subheading', 'Manage stock available to the point of sale')

@section('content')
    @php
        $productData = $products->getCollection()->map(fn ($product) => [
            'id' => $product->id,
            'name' => $product->name,
            'internal_reference' => $product->internal_reference,
            'unit_type' => $product->unit_type,
            'price' => (float) $product->price,
            'cost' => (float) $product->cost,
            'stock' => $product->stock,
            'reorder_level' => $product->reorder_level,
            'is_active' => $product->is_active,
        ])->values();
    @endphp

    <div class="grid grid-4" style="margin-bottom:16px;">
        <div class="card stat-card">
            <div><div class="stat-label">Products</div><div class="stat-value" id="statProducts">{{ $summary['products'] }}</div></div>
            <div class="stat-icon blue"><x-icon name="box" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Units on hand</div><div class="stat-value" id="statUnits">{{ \App\Support\Quantity::format($summary['units']) }}</div></div>
            <div class="stat-icon"><x-icon name="layers" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Low stock</div><div class="stat-value" id="statLowStock">{{ $summary['low_stock'] }}</div><div class="stat-note" id="statOutOfStock">{{ $summary['out_of_stock'] }} out of stock</div></div>
            <div class="stat-icon red"><x-icon name="alert" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Inventory value</div><div class="stat-value" id="statValue">₱{{ number_format((float) $summary['value'], 2) }}</div></div>
            <div class="stat-icon green"><x-icon name="peso" size="20" /></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div><h2>Stock list</h2><p>Changes here are reflected immediately in the POS</p></div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <a href="{{ route('inventory.physical.index') }}" class="btn btn-outline"><x-icon name="package" /> Physical inventory</a>
                <button type="button" id="openImport" class="btn btn-outline"><x-icon name="download" /> Import</button>
                <button type="button" id="openAdd" class="btn btn-primary"><x-icon name="plus" /> Add item</button>
            </div>
        </div>
        <div class="card-body" style="padding-bottom:12px;">
            <form method="GET" action="{{ route('inventory.index') }}" class="filter-bar" id="inventoryFilterForm" data-live-search>
                <div class="form-group" style="flex:1;">
                    <label for="q">Search</label>
                    <x-odoo-search id="q" name="q" :value="$search" placeholder="Search by name, internal reference or unit" :submit-on-clear="true" />
                </div>
                <div class="form-group" style="width:220px;">
                    <label for="sort">Sort by</label>
                    <select id="sort" name="sort" class="input" onchange="this.form.submit()">
                        <option value="reference" @selected(($sort ?? 'reference') === 'reference')>Internal reference (default)</option>
                        <option value="low_stock" @selected(($sort ?? '') === 'low_stock')>Low stock first</option>
                        <option value="out_of_stock" @selected(($sort ?? '') === 'out_of_stock')>Out of stock first</option>
                        <option value="stock_asc" @selected(($sort ?? '') === 'stock_asc')>Stock: low to high</option>
                        <option value="stock_desc" @selected(($sort ?? '') === 'stock_desc')>Stock: high to low</option>
                        <option value="name_asc" @selected(($sort ?? '') === 'name_asc')>Name: A-Z</option>
                        <option value="name_desc" @selected(($sort ?? '') === 'name_desc')>Name: Z-A</option>
                        <option value="price_asc" @selected(($sort ?? '') === 'price_asc')>Price: low to high</option>
                        <option value="price_desc" @selected(($sort ?? '') === 'price_desc')>Price: high to low</option>
                    </select>
                </div>
            </form>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:12px;">
                <span style="font-size:12px;color:#6b7280;margin-right:4px;"><x-icon name="box" /> Stock report:</span>
                <a class="btn btn-view btn-sm" target="_blank" rel="noopener" href="{{ route('inventory.report.stock', ['mode' => 'stream', 'q' => $search]) }}"><x-icon name="eye" /> View PDF</a>
                <a class="btn btn-download btn-sm" href="{{ route('inventory.report.stock', ['mode' => 'download', 'q' => $search]) }}"><x-icon name="download" /> Download PDF</a>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Internal Reference</th>
                        <th class="right">Sales Price</th>
                        <th class="right">Cost</th>
                        <th class="center">On Hand</th>
                        <th>Unit Type</th>
                        <th class="center">Reorder Level</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @include('inventory._rows', ['products' => $products])
                </tbody>
            </table>
        </div>
        <div id="inventoryPagination">
            @if ($products->hasPages())
                <div style="padding:16px 20px;">{{ $products->render() }}</div>
            @endif
        </div>
    </div>

    <div class="panel-overlay" id="productPanel">
        <aside class="side-panel">
            <div class="panel-head">
                <h3 id="panelTitle">Add item</h3>
                <button type="button" class="panel-close" id="closePanel"><x-icon name="close" size="18" /></button>
            </div>
            <div class="panel-body">
                <form id="productForm" method="POST" action="{{ route('inventory.products.store') }}">
                    @csrf
                    <div id="methodSpoof"></div>
                    <div class="form-group">
                        <label for="name">Item name</label>
                        <input id="name" name="name" class="input" type="text" maxlength="120" required>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="unit_type">Unit type</label>
                            <input id="unit_type" name="unit_type" class="input" type="text" maxlength="50" value="pcs" required>
                        </div>
                        <div class="form-group">
                            <label for="stock">On hand</label>
                            <input id="stock" name="stock" class="input" type="number" min="0" step="0.01" value="0" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="price">Sales price</label>
                            <input id="price" name="price" class="input" type="number" min="0" step="0.01" required>
                        </div>
                        <div class="form-group">
                            <label for="cost">Cost</label>
                            <input id="cost" name="cost" class="input" type="number" min="0" step="0.01">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="reorder_level">Reorder level</label>
                            <input id="reorder_level" name="reorder_level" class="input" type="number" min="0" step="1" value="5" required>
                        </div>
                        <div class="form-group">
                            <label class="checkbox-label" style="margin-top:24px;">
                                <input id="is_active" name="is_active" type="checkbox" value="1" checked>
                                Available in POS
                            </label>
                        </div>
                    </div>
                    <div class="panel-actions">
                        <button type="button" class="btn btn-outline" id="cancelPanel"><x-icon name="close" /> Cancel</button>
                        <button type="submit" class="btn btn-primary"><x-icon name="save" /> Save item</button>
                    </div>
                </form>
            </div>
        </aside>
    </div>

    <div class="panel-overlay" id="restockPanel">
        <aside class="side-panel">
            <div class="panel-head">
                <h3>Restock item</h3>
                <button type="button" class="panel-close" id="closeRestock"><x-icon name="close" size="18" /></button>
            </div>
            <div class="panel-body">
                <div class="restock-summary">
                    <strong id="restockName"></strong>
                    <span id="restockMeta"></span>
                </div>
                <form id="restockForm">
                    <div class="form-group">
                        <label for="restockAmount">Quantity to add</label>
                        <input id="restockAmount" class="input" type="number" min="0.01" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label for="restockPrice">Confirm price</label>
                        <input id="restockPrice" class="input" type="number" min="0" step="0.01" required placeholder="0.00">
                        <p class="field-error" id="restockPriceError"></p>
                    </div>
                    <div class="panel-actions">
                        <button type="button" class="btn btn-outline" id="cancelRestock"><x-icon name="close" /> Cancel</button>
                        <button type="submit" class="btn btn-primary"><x-icon name="check" /> Confirm restock</button>
                    </div>
                </form>
            </div>
        </aside>
    </div>
    <div class="panel-overlay" id="importPanel">
        <aside class="side-panel">
            <div class="panel-head">
                <h3>Bulk import items</h3>
                <button type="button" class="panel-close" id="closeImport"><x-icon name="close" size="18" /></button>
            </div>
            <div class="panel-body">
                <form id="importForm" enctype="multipart/form-data">
                    <div class="form-group">
                        <label for="importFile">CSV or Excel file</label>
                        <input id="importFile" name="file" class="input" type="file" accept=".csv,.txt,.xlsx" required>
                        <p class="field-error" id="importError"></p>
                    </div>
                    <p style="font-size:12px;color:#6b7280;line-height:1.6;">
                        Columns: Item Name, Internal Reference, Sales Price, Cost, Quantity on Hand, Unit.
                        Items are matched by Internal Reference: existing ones are updated, new references are added.
                    </p>
                    <div class="panel-actions" style="justify-content:space-between;">
                        <a href="{{ route('inventory.products.import.template') }}" class="btn btn-outline"><x-icon name="download" /> Template</a>
                        <div style="display:flex;gap:8px;">
                            <button type="button" class="btn btn-outline" id="cancelImport"><x-icon name="close" /> Cancel</button>
                            <button type="submit" class="btn btn-primary" id="importSubmit"><x-icon name="save" /> Import</button>
                        </div>
                    </div>
                </form>
            </div>
        </aside>
    </div>
@endsection

@push('scripts')
<script>
    let products = @json($productData->values());
    const inventoryListUrl = '{{ route('inventory.products.list') }}';
    const importUrl = '{{ route('inventory.products.import') }}';
    const importPanel = document.getElementById('importPanel');
    const importForm = document.getElementById('importForm');
    const importError = document.getElementById('importError');
    const importSubmit = document.getElementById('importSubmit');
    const panel = document.getElementById('productPanel');
    const form = document.getElementById('productForm');
    const storeUrl = '{{ route('inventory.products.store') }}';
    const updateUrl = '{{ route('inventory.products.update', ['product' => '__ID__']) }}';
    const restockUrl = '{{ route('inventory.products.restock', ['product' => '__ID__']) }}';
    const deleteUrl = '{{ route('inventory.products.destroy', ['product' => '__ID__']) }}';
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    const restockPanel = document.getElementById('restockPanel');
    const restockForm = document.getElementById('restockForm');
    const restockName = document.getElementById('restockName');
    const restockMeta = document.getElementById('restockMeta');
    const restockPrice = document.getElementById('restockPrice');
    const restockPriceError = document.getElementById('restockPriceError');
    let restockProduct = null;

    function openPanel(product) {
        form.reset();
        document.getElementById('methodSpoof').innerHTML = '';
        form.action = storeUrl;
        document.getElementById('panelTitle').textContent = 'Add item';
        document.getElementById('is_active').checked = true;

        if (product) {
            form.action = updateUrl.replace('__ID__', product.id);
            document.getElementById('methodSpoof').innerHTML = '<input type="hidden" name="_method" value="PUT">';
            document.getElementById('panelTitle').textContent = 'Edit item';
            ['name', 'unit_type', 'price', 'cost', 'stock', 'reorder_level'].forEach((field) => {
                document.getElementById(field).value = product[field] ?? '';
            });
            document.getElementById('is_active').checked = Boolean(product.is_active);
        }
        panel.classList.add('show');
    }

    function closePanel() {
        panel.classList.remove('show');
    }

    function findProduct(id) {
        return products.find((product) => product.id === Number(id));
    }

    function clearRestockErrors() {
        restockPriceError.textContent = '';
    }

    function openRestock(product) {
        restockProduct = product;
        restockForm.reset();
        clearRestockErrors();
        restockName.textContent = product.name;
        restockMeta.textContent = product.internal_reference + ' · ' + product.stock + ' on hand · price ' + '₱' + Number(product.price).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
        restockPanel.classList.add('show');
        document.getElementById('restockAmount').focus();
    }

    function closeRestock() {
        restockPanel.classList.remove('show');
        restockProduct = null;
    }

    document.getElementById('openAdd').addEventListener('click', () => openPanel(null));
    document.getElementById('closePanel').addEventListener('click', closePanel);
    document.getElementById('cancelPanel').addEventListener('click', closePanel);
    panel.addEventListener('click', (event) => {
        if (event.target === panel) closePanel();
    });

    document.getElementById('closeRestock').addEventListener('click', closeRestock);
    document.getElementById('cancelRestock').addEventListener('click', closeRestock);
    restockPanel.addEventListener('click', (event) => {
        if (event.target === restockPanel) closeRestock();
    });

    restockForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!restockProduct) return;
        clearRestockErrors();

        const amount = Number(document.getElementById('restockAmount').value);
        const price = Number(restockPrice.value);

        if (!Number.isFinite(price) || price.toFixed(2) !== Number(restockProduct.price).toFixed(2)) {
            restockPriceError.textContent = 'Price does not match this item.';
            return;
        }

        const response = await fetch(restockUrl.replace('__ID__', restockProduct.id), {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ amount, price }),
        });

        if (response.ok) {
            swalToast.fire({ icon: 'success', title: 'Stock updated' });
            closeRestock();
            setTimeout(() => window.location.reload(), 800);
            return;
        }

        if (response.status === 422) {
            const data = await response.json();
            if (data.errors && data.errors.price) restockPriceError.textContent = data.errors.price[0];
            return;
        }

        Swal.fire({ icon: 'error', title: 'Could not update stock' });
    });

    function closeImport() {
        importPanel.classList.remove('show');
        importForm.reset();
        importError.textContent = '';
    }

    document.getElementById('openImport').addEventListener('click', () => {
        importError.textContent = '';
        importPanel.classList.add('show');
    });
    document.getElementById('closeImport').addEventListener('click', closeImport);
    document.getElementById('cancelImport').addEventListener('click', closeImport);
    importPanel.addEventListener('click', (event) => {
        if (event.target === importPanel) closeImport();
    });

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value;
        return div.innerHTML;
    }

    async function refreshInventory() {
        const params = new URLSearchParams(window.location.search);
        params.delete('page');
        const query = params.toString();
        const response = await fetch(inventoryListUrl + (query ? '?' + query : ''), {
            headers: { 'Accept': 'application/json' },
        });
        if (!response.ok) return;

        const data = await response.json();
        products = data.products;
        document.querySelector('tbody').innerHTML = data.rows;
        document.getElementById('inventoryPagination').innerHTML = data.pagination
            ? '<div style="padding:16px 20px;">' + data.pagination + '</div>'
            : '';
        document.getElementById('statProducts').textContent = data.stats.products;
        document.getElementById('statUnits').textContent = data.stats.units;
        document.getElementById('statLowStock').textContent = data.stats.low_stock;
        document.getElementById('statOutOfStock').textContent = data.stats.out_of_stock + ' out of stock';
        document.getElementById('statValue').textContent = data.stats.value;
    }

    importForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        importError.textContent = '';

        const fileInput = document.getElementById('importFile');
        if (!fileInput.files.length) {
            importError.textContent = 'Choose a file to import.';
            return;
        }

        const body = new FormData();
        body.append('file', fileInput.files[0]);

        importSubmit.disabled = true;

        try {
            const response = await fetch(importUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body,
            });
            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                importError.textContent = data.message || 'Import failed. Please check the file.';
                return;
            }

            closeImport();
            await refreshInventory();
            try {
                localStorage.setItem('inventory:updated', String(Date.now()));
            } catch (error) {
                // Ignore storage failures (private mode); the POS still refreshes on reload.
            }

            if (data.errors && data.errors.length) {
                Swal.fire({
                    icon: 'warning',
                    title: data.message,
                    html: '<div style="text-align:left;font-size:13px;">'
                        + data.errors.map((error) => '<div>' + escapeHtml(error) + '</div>').join('')
                        + '</div>',
                });
            } else {
                swalToast.fire({ icon: 'success', title: data.message });
            }
        } catch (error) {
            importError.textContent = 'Import failed. Please try again.';
        } finally {
            importSubmit.disabled = false;
        }
    });

    document.querySelector('tbody').addEventListener('click', (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        const product = findProduct(button.dataset.id);
        if (!product) return;

        if (button.dataset.action === 'edit') {
            openPanel(product);
        }

        if (button.dataset.action === 'restock') {
            openRestock(product);
        }

        if (button.dataset.action === 'delete') {
            Swal.fire({
                icon: 'warning',
                title: 'Delete ' + product.name + '?',
                text: 'Past sales will keep their item history.',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                confirmButtonText: 'Yes, delete',
            }).then(async (result) => {
                if (!result.isConfirmed) return;
                const response = await fetch(deleteUrl.replace('__ID__', product.id), {
                    method: 'DELETE',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                });
                if (response.ok) {
                    swalToast.fire({ icon: 'success', title: 'Item deleted' });
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    Swal.fire({ icon: 'error', title: 'Could not delete item' });
                }
            });
        }
    });
</script>
@endpush

