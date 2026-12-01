<?php

namespace App\Support;

use App\Models\Product;
use App\Models\StockMovement;

class StockLedger
{
    /**
     * Record a stock movement for a product.
     */
    public static function record(
        Product $product,
        float $before,
        float $after,
        string $type,
        ?string $reference = null,
        ?int $userId = null,
        ?string $notes = null
    ): StockMovement {
        return StockMovement::create([
            'product_id' => $product->id,
            'user_id' => $userId,
            'type' => $type,
            'quantity_delta' => Quantity::round($after - $before),
            'stock_before' => Quantity::round($before),
            'stock_after' => Quantity::round($after),
            'reference' => $reference,
            'notes' => $notes,
        ]);
    }
}
