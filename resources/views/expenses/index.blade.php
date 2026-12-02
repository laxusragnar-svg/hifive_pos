@php
    $baseQuery = array_filter([
        'from' => $summary['from'],
        'to' => $summary['to'],
        'q' => $search,
    ], fn ($value) => $value !== '' && $value !== null);
    $tabQuery = fn (string $category) => route('expenses.index', array_merge($baseQuery, $category === '' ? [] : ['category' => $category]));
    $netTone = $summary['net'] >= 0 ? 'success' : 'danger';
@endphp
@extends('layouts.app')

@section('title', 'Expenses')
@section('heading', 'Expenses')
@section('subheading', 'Track purchases and miscellaneous operating costs against sales')

@section('content')
    <div class="expense-page-tabs" role="tablist" aria-label="Expense views">
        <button type="button" class="expense-page-tab is-active" data-expense-tab="records" aria-selected="true">Expense Records</button>
        <button type="button" class="expense-page-tab" data-expense-tab="quick" aria-selected="false">Quick Entry</button>
    </div>

    <div class="expense-tab-panel" data-expense-panel="records">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2>Expense records</h2>
                    <p>Filter by date range, category and search text</p>
                </div>
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <span class="badge badge-info">{{ $expenses->total() }} total records</span>
                    <button type="button" class="btn btn-primary btn-sm" data-expense-open-quick><x-icon name="plus" /> Add Expense</button>
                </div>
            </div>
            <div class="card-body" style="padding-bottom:12px;">
                <div class="expense-tabs">
                    <a href="{{ $tabQuery('') }}" class="expense-tab {{ $category === '' ? 'is-active' : '' }}">All</a>
                    <a href="{{ $tabQuery('purchases') }}" class="expense-tab {{ $category === 'purchases' ? 'is-active' : '' }}">Purchases</a>
                    <a href="{{ $tabQuery('miscellaneous') }}" class="expense-tab {{ $category === 'miscellaneous' ? 'is-active' : '' }}">Miscellaneous</a>
                </div>
                <form method="GET" action="{{ route('expenses.index') }}" class="filter-bar expense-filter-bar" data-live-search>
                    <div class="form-group expense-search-group">
                        <label for="q">Search</label>
                        <x-odoo-search id="q" name="q" :value="$search" placeholder="Item, reference or notes" :submit-on-clear="true" />
                    </div>
                    <div class="form-group" style="width:170px;">
                        <label for="from">From</label>
                        <input id="from" name="from" class="input" type="date" value="{{ $summary['from'] }}">
                    </div>
                    <div class="form-group" style="width:170px;">
                        <label for="to">To</label>
                        <input id="to" name="to" class="input" type="date" value="{{ $summary['to'] }}">
                    </div>
                    @if ($category !== '')
                        <input type="hidden" name="category" value="{{ $category }}">
                    @endif
                    <div class="form-group" style="width:auto;">
                        <label>&nbsp;</label>
                        <button type="submit" class="btn btn-outline btn-block"><x-icon name="search" /> Filter</button>
                    </div>
                </form>
            </div>
            <div class="table-wrap">
                <table class="expense-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Category</th>
                            <th>Item / Description</th>
                            <th class="right">Amount</th>
                            <th>Linked Receipt / Supplier</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($expenses as $expense)
                            <tr>
                                <td>{{ $expense->date?->format('M d, Y') }}</td>
                                <td><span class="badge badge-{{ $expense->category_tone }}">{{ $expense->category_label }}</span></td>
                                <td>
                                    <strong>{{ $expense->item }}</strong>
                                    @if ($expense->notes)
                                        <br><span style="font-size:11px;color:#6b7280;">{{ $expense->notes }}</span>
                                    @endif
                                </td>
                                <td class="right"><strong>₱{{ number_format((float) $expense->amount, 2) }}</strong></td>
                                <td>
                                    @if ($expense->receipt)
                                        <a href="{{ route('inventory.receipts.show', $expense->receipt) }}" class="expense-link">{{ $expense->receipt->reference }}</a>
                                        <span class="expense-link-meta">{{ $expense->receipt->partner_name }}</span>
                                    @elseif ($expense->reference)
                                        {{ $expense->reference }}
                                    @else
                                        <span style="color:#94a3b8;">—</span>
                                    @endif
                                </td>
                                <td style="text-align:right;">
                                    <form method="POST" action="{{ route('expenses.destroy', $expense) }}" style="display:inline;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm"><x-icon name="trash" size="13" /> Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="empty-state">No expenses match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($expenses->hasPages())
                <div class="card-body" style="padding-top:0;">{{ $expenses->links() }}</div>
            @endif
        </div>
    </div>

    <div class="expense-tab-panel" data-expense-panel="quick" hidden>
        <div class="card">
            <div class="card-header">
                <div><h2>Quick entry</h2><p>Add a purchase or miscellaneous expense without leaving this page</p></div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('expenses.store') }}" class="expense-form" id="expenseForm">
                    @csrf
                    <div class="form-row">
                        <div class="form-group">
                            <label for="expense_date">Date</label>
                            <input id="expense_date" name="date" type="date" class="input" value="{{ old('date', today()->toDateString()) }}" required>
                        </div>
                        <div class="form-group">
                            <label for="expense_category">Category</label>
                            <select id="expense_category" name="category" class="input" required>
                                <option value="purchases" @selected(old('category', 'purchases') === 'purchases')>Purchases</option>
                                <option value="miscellaneous" @selected(old('category') === 'miscellaneous')>Miscellaneous</option>
                            </select>
                        </div>
                        <div class="form-group expense-item-group">
                            <label for="expense_item">Item / Description</label>
                            <input
                                id="expense_item"
                                name="item"
                                type="text"
                                class="input"
                                list="expenseItemSuggestions"
                                value="{{ old('item') }}"
                                placeholder="Coco Lumber, Tubil / fuel, Labor..."
                                autocomplete="off"
                                maxlength="255"
                                required
                            >
                            <datalist id="expenseItemSuggestions">
                                @foreach ($itemSuggestions as $suggestion)
                                    <option value="{{ $suggestion }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                        <div class="form-group">
                            <label for="expense_amount">Amount (₱)</label>
                            <input id="expense_amount" name="amount" type="number" class="input" min="0.01" step="0.01" value="{{ old('amount') }}" placeholder="0.00" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="expense_reference">Supplier / Reference</label>
                            <input
                                id="expense_reference"
                                name="reference"
                                type="text"
                                class="input"
                                list="expenseSupplierSuggestions"
                                value="{{ old('reference') }}"
                                placeholder="Supplier name or receipt note"
                                autocomplete="off"
                                maxlength="255"
                            >
                            <datalist id="expenseSupplierSuggestions">
                                @foreach ($receipts->pluck('partner_name')->unique() as $supplier)
                                    <option value="{{ $supplier }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                        <div class="form-group">
                            <label for="expense_receipt">Linked Receipt (optional)</label>
                            <select id="expense_receipt" name="inventory_document_id" class="input">
                                <option value="">No linked receipt</option>
                                @foreach ($receipts as $receipt)
                                    <option
                                        value="{{ $receipt->id }}"
                                        data-partner="{{ $receipt->partner_name }}"
                                        data-date="{{ $receipt->scheduled_date?->toDateString() }}"
                                        @selected(old('inventory_document_id') == $receipt->id)
                                    >
                                        {{ $receipt->reference }} — {{ $receipt->partner_name }} ({{ $receipt->status_label }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group expense-notes-group">
                            <label for="expense_notes">Notes</label>
                            <input id="expense_notes" name="notes" type="text" class="input" value="{{ old('notes') }}" placeholder="Optional notes" maxlength="1000">
                        </div>
                        <div class="form-group expense-submit-group">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn btn-primary btn-block"><x-icon name="plus" /> Record expense</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="grid grid-4" style="margin-top:16px;">
        <div class="card stat-card">
            <div><div class="stat-label">Total Purchases</div><div class="stat-value">₱{{ number_format((float) $summary['purchases'], 2) }}</div><div class="stat-note">For selected date range</div></div>
            <div class="stat-icon blue"><x-icon name="box" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Total Miscellaneous</div><div class="stat-value">₱{{ number_format((float) $summary['miscellaneous'], 2) }}</div><div class="stat-note">For selected date range</div></div>
            <div class="stat-icon warning"><x-icon name="tag" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Overall Expenses</div><div class="stat-value">₱{{ number_format((float) $summary['overall'], 2) }}</div><div class="stat-note">Purchases + miscellaneous</div></div>
            <div class="stat-icon red"><x-icon name="receipt" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Net Cash</div><div class="stat-value">₱{{ number_format((float) $summary['net'], 2) }}</div><div class="stat-note">Daily sales ₱{{ number_format((float) $summary['sales'], 2) }} minus expenses</div></div>
            <div class="stat-icon {{ $netTone === 'success' ? 'green' : 'red' }}"><x-icon name="trend-up" size="20" /></div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const receiptSelect = document.getElementById('expense_receipt');
                const referenceInput = document.getElementById('expense_reference');
                const categorySelect = document.getElementById('expense_category');

                if (receiptSelect && referenceInput) {
                    receiptSelect.addEventListener('change', function () {
                        const option = receiptSelect.options[receiptSelect.selectedIndex];
                        if (!receiptSelect.value) return;
                        if (option.dataset.partner && !referenceInput.value.trim()) {
                            referenceInput.value = option.dataset.partner;
                        }
                        if (categorySelect) categorySelect.value = 'purchases';
                    });
                }

                const tabs = document.querySelectorAll('[data-expense-tab]');
                const panels = document.querySelectorAll('[data-expense-panel]');
                const openQuickButtons = document.querySelectorAll('[data-expense-open-quick]');

                function activateExpenseTab(name) {
                    tabs.forEach((tab) => {
                        const active = tab.dataset.expenseTab === name;
                        tab.classList.toggle('is-active', active);
                        tab.setAttribute('aria-selected', active ? 'true' : 'false');
                    });

                    panels.forEach((panel) => {
                        panel.hidden = panel.dataset.expensePanel !== name;
                    });
                }

                tabs.forEach((tab) => {
                    tab.addEventListener('click', function () {
                        activateExpenseTab(tab.dataset.expenseTab);
                    });
                });

                openQuickButtons.forEach((button) => {
                    button.addEventListener('click', function () {
                        activateExpenseTab('quick');
                    });
                });

                const requestedTab = new URLSearchParams(window.location.search).get('tab');
                activateExpenseTab(requestedTab === 'quick' ? 'quick' : 'records');

                document.querySelectorAll('form').forEach((form) => {
                    const methodInput = form.querySelector('input[name="_method"]');
                    if (!methodInput || methodInput.value !== 'DELETE') return;

                    form.addEventListener('submit', function (event) {
                        if (form.dataset.confirmed === '1') {
                            delete form.dataset.confirmed;
                            return;
                        }

                        event.preventDefault();
                        Swal.fire({
                            icon: 'warning',
                            title: 'Delete this expense?',
                            text: 'This action cannot be undone.',
                            showCancelButton: true,
                            confirmButtonText: 'Yes, delete',
                            confirmButtonColor: '#dc2626',
                        }).then((result) => {
                            if (!result.isConfirmed) return;
                            form.dataset.confirmed = '1';
                            form.requestSubmit();
                        });
                    });
                });
            });
        </script>
    @endpush
@endsection