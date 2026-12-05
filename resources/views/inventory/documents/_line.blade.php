@php
    $product = $item?->product;
    $productName = $product?->name ?? '';
    $unit = $item?->unit_type ?? ($product?->unit_type ?? '');
    $demand = $item?->demand ?? '';
@endphp
<tr data-document-row>
    <td class="doc-product-cell">
        @if ($readOnly)
            <strong>{{ $productName ?: '&mdash;' }}</strong>
            @if ($product)<br><span class="doc-ref">{{ $product->internal_reference }}</span>@endif
        @else
            <div class="product-picker" data-product-picker>
                <input
                    type="text"
                    class="input product-picker-input"
                    data-product-search
                    value="{{ $productName }}"
                    placeholder="Search by SKU or name"
                    autocomplete="off"
                >
                <input type="hidden" name="items[{{ $index }}][product_id]" data-product-id value="{{ $product?->id }}">
                <div class="product-picker-menu" data-product-menu></div>
            </div>
            <small class="doc-stock" data-product-stock>{{ $product ? 'On hand: '.\App\Support\Quantity::format($product->stock) : '' }}</small>
        @endif
    </td>
    <td>
        @if ($readOnly)
            {{ $item?->description ?: '—' }}
        @else
            <input type="text" class="input" data-description name="items[{{ $index }}][description]" value="{{ old('items.'.$index.'.description', $item?->description) }}" placeholder="Description" maxlength="255">
        @endif
    </td>
    <td class="right">
        @if ($readOnly)
            <strong>{{ \App\Support\Quantity::format($demand) }}</strong>
        @else
            <input type="number" class="input doc-demand" name="items[{{ $index }}][demand]" min="0.01" step="0.01" value="{{ old('items.'.$index.'.demand', $demand) }}" placeholder="0" data-demand required>
        @endif
    </td>
    <td>
        @if ($readOnly)
            {{ $unit ?: '—' }}
        @else
            <input type="text" class="input doc-unit" name="items[{{ $index }}][unit_type]" value="{{ $unit }}" data-unit readonly>
        @endif
    </td>
    <td class="right">
        @if (! $readOnly)
            <button type="button" class="btn btn-danger btn-sm" data-remove-row aria-label="Remove product">
                <x-icon name="trash" size="13" />
            </button>
        @endif
    </td>
</tr>
