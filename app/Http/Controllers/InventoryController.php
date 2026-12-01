<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Support\Quantity;
use App\Support\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $terms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $sort = (string) $request->query('sort', 'reference');

        $query = Product::query();
        foreach ($terms as $term) {
            $query->search($term);
        }

        $query = match ($sort) {
            'low_stock' => $query->orderByRaw('CASE WHEN stock <= reorder_level THEN 0 ELSE 1 END')->orderBy('stock')->orderBy('id'),
            'out_of_stock' => $query->orderByRaw('CASE WHEN stock = 0 THEN 0 ELSE 1 END')->orderBy('stock')->orderBy('id'),
            'stock_asc' => $query->orderBy('stock')->orderBy('id'),
            'stock_desc' => $query->orderByDesc('stock')->orderBy('id'),
            'name_asc' => $query->orderBy('name')->orderBy('id'),
            'name_desc' => $query->orderByDesc('name')->orderBy('id'),
            'price_asc' => $query->orderBy('price')->orderBy('id'),
            'price_desc' => $query->orderByDesc('price')->orderBy('id'),
            default => $query->orderBy('id'),
        };

        $products = $query->paginate(10)->withQueryString();

        $summary = [
            'products' => Product::count(),
            'units' => Quantity::round(Product::sum('stock')),
            'low_stock' => Product::active()->lowStock()->count(),
            'out_of_stock' => Product::where('stock', 0)->count(),
            'value' => Product::active()->get()->sum('stock_value'),
        ];

        return view('inventory.index', compact(
            'products',
            'summary',
            'search',
            'sort'
        ));
    }

    public function store(Request $request)
    {
        $data = $this->validateProduct($request);

        $product = Product::create($data);

        if ($product->stock > 0) {
            StockLedger::record(
                $product,
                0,
                (float) $product->stock,
                StockMovement::TYPE_INITIAL,
                'Opening stock',
                $request->user()?->id
            );
        }

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Item added',
            'text' => $data['name'].' is now available in the POS.',
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validateProduct($request, $product);
        $before = Quantity::round($product->stock);

        $product->update($data);

        if (Quantity::round($product->stock) !== $before) {
            StockLedger::record(
                $product,
                $before,
                Quantity::round($product->stock),
                StockMovement::TYPE_ADJUSTMENT,
                'Product edit',
                $request->user()?->id,
                'Stock changed while editing the product.'
            );
        }

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Item updated',
            'text' => $product->name.' has been saved.',
        ]);
    }

    public function restock(Request $request, Product $product)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000', 'decimal:0,2'],
            'price' => ['required', 'numeric', 'min:0'],
        ]);

        if (round((float) $data['price'], 2) !== round((float) $product->price, 2)) {
            throw ValidationException::withMessages([
                'price' => 'Price does not match this item.',
            ]);
        }

        $amount = Quantity::round($data['amount']);
        $before = Quantity::round($product->stock);
        $after = Quantity::round($before + $amount);
        $product->increment('stock', $amount);

        StockLedger::record(
            $product,
            $before,
            $after,
            StockMovement::TYPE_RESTOCK,
            'Manual restock',
            $request->user()?->id
        );

        return response()->json([
            'message' => Quantity::format($amount).' units added to '.$product->name.'.',
            'stock' => $after,
        ]);
    }

    public function destroy(Product $product)
    {
        $name = $product->name;
        $product->delete();

        if (request()->expectsJson()) {
            return response()->json(['message' => $name.' was deleted from inventory.']);
        }

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Item removed',
            'text' => $name.' was deleted from inventory.',
        ]);
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit_type' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'stock' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'reorder_level' => ['required', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['category'] = $product?->category ?? 'General';
        $data['cost'] = $data['cost'] ?? 0;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
