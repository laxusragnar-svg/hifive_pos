@forelse ($products as $product)
    <tr>
        <td><strong>{{ $product->name }}</strong></td>
        <td>{{ $product->internal_reference }}</td>
        <td class="right">₱{{ number_format((float) $product->price, 2) }}</td>
        <td class="right">₱{{ number_format((float) $product->cost, 2) }}</td>
        <td class="center"><strong>{{ $product->stock }}</strong></td>
        <td>{{ $product->unit_type }}</td>
        <td class="center">{{ $product->reorder_level }}</td>
        <td>
            @if (! $product->is_active)
                <span class="badge badge-muted">Inactive</span>
            @elseif ($product->stock <= 0)
                <span class="badge badge-danger">Out of stock</span>
            @elseif ($product->is_low_stock)
                <span class="badge badge-warning">Low stock</span>
            @else
                <span class="badge badge-success">In stock</span>
            @endif
        </td>
        <td style="text-align:right;white-space:nowrap;">
            <button type="button" class="btn btn-outline btn-sm" data-action="edit" data-id="{{ $product->id }}"><x-icon name="edit" /> Edit</button>
            <button type="button" class="btn btn-dark btn-sm" data-action="restock" data-id="{{ $product->id }}"><x-icon name="restock" /> Restock</button>
            <button type="button" class="btn btn-danger btn-sm" data-action="delete" data-id="{{ $product->id }}"><x-icon name="trash" /> Delete</button>
        </td>
    </tr>
@empty
    <tr><td colspan="9" class="empty-state">No products found.</td></tr>
@endforelse
