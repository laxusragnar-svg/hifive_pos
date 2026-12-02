<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    public const CATEGORY_PURCHASES = 'purchases';

    public const CATEGORY_MISCELLANEOUS = 'miscellaneous';

    protected $fillable = [
        'date',
        'category',
        'item',
        'amount',
        'reference',
        'supplier_id',
        'inventory_document_id',
        'user_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'amount' => 'float',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(InventoryDocument::class, 'inventory_document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getCategoryLabelAttribute(): string
    {
        return $this->category === self::CATEGORY_PURCHASES ? 'Purchases' : 'Miscellaneous';
    }

    public function getCategoryToneAttribute(): string
    {
        return $this->category === self::CATEGORY_PURCHASES ? 'info' : 'warning';
    }
}
