<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Support\Quantity;
use App\Support\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PhysicalInventoryController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $terms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $query = Product::query();
        foreach ($terms as $term) {
            $query->search($term);
        }

        $products = $query
            ->orderBy('id')
            ->paginate(12)
            ->withQueryString();

        return view('inventory.physical', compact('products', 'search'));
    }

    public function apply(Request $request, Product $product)
    {
        $data = $request->validate([
            'counted' => ['required', 'numeric', 'min:0', 'max:6', 'decimal:0,2'],
        ], [
            'counted.max' => 'Counted quantity cannot be more than 6.',
        ]);

        $result = DB::transaction(function () use ($request, $product, $data) {
            $locked = Product::whereKey($product->getKey())->lockForUpdate()->firstOrFail();

            return $this->recordCount($locked, Quantity::round($data['counted']), $request->user()?->id);
        });

        return response()->json([
            'message' => abs($result['delta']) < 0.005
                ? 'Count confirmed for '.$result['product']->name.'.'
                : 'Stock updated for '.$result['product']->name.'.',
            'product' => $this->productPayload($result['product'], $result['delta']),
        ]);
    }

    public function applyAll(Request $request)
    {
        $data = $request->validate([
            'counts' => ['required', 'array', 'min:1'],
            'counts.*.product_id' => ['required', 'integer'],
            'counts.*.counted' => ['required', 'numeric', 'min:0', 'max:6', 'decimal:0,2'],
        ], [
            'counts.*.counted.max' => 'Each counted quantity cannot be more than 6.',
        ]);

        $entries = [];
        foreach ($data['counts'] as $entry) {
            $entries[(int) $entry['product_id']] = Quantity::round($entry['counted']);
        }

        $results = [];
        $skipped = [];
        $userId = $request->user()?->id;

        DB::transaction(function () use ($entries, $userId, &$results, &$skipped) {
            $products = Product::whereIn('id', array_keys($entries))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($entries as $productId => $counted) {
                $product = $products->get($productId);

                if (! $product) {
                    $skipped[] = $productId;

                    continue;
                }

                $result = $this->recordCount($product, $counted, $userId);
                $results[] = $this->productPayload($result['product'], $result['delta']);
            }
        });

        $applied = count($results);

        return response()->json([
            'message' => $applied === 0
                ? 'No inventory counts were applied.'
                : $applied.' inventory count'.($applied === 1 ? '' : 's').' applied.',
            'applied' => $applied,
            'skipped' => $skipped,
            'products' => $results,
        ]);
    }

    public function history(Product $product)
    {
        $movements = $product->stockMovements()
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'product' => $this->productPayload($product),
            'movements' => $movements->map(fn (StockMovement $movement) => [
                'id' => $movement->id,
                'type' => $movement->type,
                'type_label' => $movement->type_label,
                'type_tone' => $movement->type_tone,
                'quantity_delta' => $movement->quantity_delta,
                'stock_before' => $movement->stock_before,
                'stock_after' => $movement->stock_after,
                'reference' => $movement->reference,
                'notes' => $movement->notes,
                'user' => $movement->user?->name,
                'created_at' => $movement->created_at?->toIso8601String(),
                'created_at_label' => $movement->created_at?->format('M d, Y h:i A'),
            ])->values(),
        ]);
    }

    /**
     * Apply a physical count to a locked product and record the movement.
     *
     * @return array{product: Product, delta: float}
     */
    private function recordCount(Product $product, float $counted, ?int $userId): array
    {
        $before = Quantity::round($product->stock);
        $counted = Quantity::round($counted);
        $delta = Quantity::round($counted - $before);

        $product->stock = $counted;
        $product->last_counted_at = now();
        $product->save();

        StockLedger::record(
            $product,
            $before,
            $counted,
            StockMovement::TYPE_PHYSICAL,
            'Physical inventory',
            $userId,
            abs($delta) < 0.005
                ? 'Counted quantity matched the system stock.'
                : 'Counted quantity adjusted from '.Quantity::format($before).' to '.Quantity::format($counted).'.'
        );

        return ['product' => $product, 'delta' => $delta];
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(Product $product, ?float $difference = null): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->internal_reference,
            'on_hand' => Quantity::round($product->stock),
            'unit_type' => $product->unit_type,
            'difference' => $difference,
            'last_counted_at' => $product->last_counted_at?->toIso8601String(),
            'last_counted_label' => $product->last_counted_at?->format('M d, Y'),
            'last_counted_time' => $product->last_counted_at?->format('M d, Y h:i A'),
            'last_counted_time_only' => $product->last_counted_at?->format('h:i A'),
        ];
    }
}
