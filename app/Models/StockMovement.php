<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    public const TYPE_SALE = 'sale';

    public const TYPE_RESTOCK = 'restock';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_PHYSICAL = 'physical';

    public const TYPE_INITIAL = 'initial';

    public const TYPE_REFUND = 'refund';

    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_DELIVERY = 'delivery';

    protected $fillable = [
        'product_id',
        'user_id',
        'type',
        'quantity_delta',
        'stock_before',
        'stock_after',
        'reference',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity_delta' => 'float',
            'stock_before' => 'float',
            'stock_after' => 'float',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_SALE => 'Sale',
            self::TYPE_RESTOCK => 'Restock',
            self::TYPE_PHYSICAL => 'Physical count',
            self::TYPE_INITIAL => 'Opening stock',
            self::TYPE_REFUND => 'Refund',
            self::TYPE_RECEIPT => 'Receipt',
            self::TYPE_DELIVERY => 'Delivery',
            default => 'Adjustment',
        };
    }

    public function getTypeToneAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_SALE => 'danger',
            self::TYPE_RESTOCK => 'success',
            self::TYPE_PHYSICAL => 'info',
            self::TYPE_INITIAL => 'muted',
            self::TYPE_REFUND => 'info',
            self::TYPE_RECEIPT => 'success',
            self::TYPE_DELIVERY => 'danger',
            default => 'warning',
        };
    }
}
