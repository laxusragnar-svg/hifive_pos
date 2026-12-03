@php
    $isReceipt = $type === \App\Models\InventoryDocument::TYPE_RECEIPT;
    $plural = $isReceipt ? 'receipts' : 'deliveries';
    $title = $isReceipt ? 'Inventory Receipts' : 'Inventory Deliveries (OUT)';
    $subtitle = $isReceipt
        ? 'Record incoming stock from suppliers and update inventory on validation'
        : 'Record outgoing stock to customers and deduct inventory on validation';
    $createRoute = route('inventory.'.$plural.'.create');
    $showRouteName = 'inventory.'.$plural.'.show';
@endphp
@extends('layouts.app')

@section('title', $title)
@section('heading', $title)
@section('subheading', $subtitle)

@section('actions')
    <a href="{{ $createRoute }}" class="btn btn-primary"><x-icon name="plus" /> New</a>
@endsection

@section('content')
    <div class="grid grid-4" style="margin-bottom:16px;">
        <div class="card stat-card">
            <div><div class="stat-label">Total</div><div class="stat-value">{{ $counts['total'] }}</div></div>
            <div class="stat-icon blue"><x-icon name="list" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Draft</div><div class="stat-value">{{ $counts['draft'] }}</div></div>
            <div class="stat-icon muted"><x-icon name="edit" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Ready (To Do)</div><div class="stat-value">{{ $counts['ready'] }}</div></div>
            <div class="stat-icon warning"><x-icon name="check" size="20" /></div>
        </div>
        <div class="card stat-card">
            <div><div class="stat-label">Done</div><div class="stat-value">{{ $counts['done'] }}</div></div>
            <div class="stat-icon success"><x-icon name="check" size="20" /></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2>{{ $isReceipt ? 'Receipts' : 'Deliveries' }}</h2>
                <p>{{ $isReceipt ? 'Draft, ready and validated inbound stock documents' : 'Draft, ready and validated outbound stock documents' }}</p>
            </div>
            <span class="badge badge-info">{{ $documents->total() }} total records</span>
        </div>
        <div class="card-body" style="padding-bottom:12px;">
            <form method="GET" action="{{ route('inventory.'.$plural.'.index') }}" class="filter-bar" data-live-search>
                <div class="form-group" style="flex:1;">
                    <label for="q">Search</label>
                    <x-odoo-search id="q" name="q" :value="$search" placeholder="Reference, partner or source document" :submit-on-clear="true" />
                </div>
                <div class="form-group" style="width:200px;">
                    <label for="status">Status</label>
                    <select id="status" name="status" class="input" onchange="this.form.submit()">
                        <option value="" @selected($status === '')>All statuses</option>
                        <option value="draft" @selected($status === 'draft')>Draft</option>
                        <option value="ready" @selected($status === 'ready')>Ready</option>
                        <option value="done" @selected($status === 'done')>Done</option>
                        <option value="cancelled" @selected($status === 'cancelled')>Cancelled</option>
                    </select>
                </div>
            </form>
        </div>
        <div class="table-wrap">
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>{{ $isReceipt ? 'Receive From' : 'Delivery Address / Customer' }}</th>
                        <th>Operation Type</th>
                        <th>Scheduled Date</th>
                        <th>Source Document</th>
                        <th class="center">Lines</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($documents as $document)
                        <tr>
                            <td><strong>{{ $document->reference }}</strong></td>
                            <td>{{ $document->partner_name }}</td>
                            <td>{{ $document->operation_type }}</td>
                            <td>{{ $document->scheduled_date?->format('M d, Y') }}</td>
                            <td>{{ $document->source_document ?: '—' }}</td>
                            <td class="center">{{ $document->items_count }}</td>
                            <td><span class="badge badge-{{ $document->status_tone }}">{{ $document->status_label }}</span></td>
                            <td style="text-align:right;">
                                <a href="{{ route($showRouteName, $document) }}" class="btn btn-outline btn-sm"><x-icon name="eye" /> View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty-state">No {{ $isReceipt ? 'receipts' : 'deliveries' }} match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($documents->hasPages())
            <div class="card-body" style="padding-top:0;">{{ $documents->links() }}</div>
        @endif
    </div>
@endsection