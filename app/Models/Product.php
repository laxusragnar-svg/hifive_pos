<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'internal_reference',
        'category',
        'unit_type',
        'price',
        'cost',
        'stock',
        'reorder_level',
        'is_active',
        'last_counted_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'cost' => 'decimal:2',
            'stock' => 'float',
            'reorder_level' => 'integer',
            'is_active' => 'boolean',
            'last_counted_at' => 'datetime',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeLowStock($query)
    {
        return $query->whereColumn('stock', '<=', 'reorder_level');
    }

    /**
     * Case-insensitive search across the name, unit and internal reference.
     */
    public function scopeSearch($query, string $term)
    {
        $like = '%'.mb_strtolower(trim($term)).'%';

        return $query->where(function ($query) use ($like) {
            $query->whereRaw('LOWER(name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(unit_type) LIKE ?', [$like])
                ->orWhereRaw('LOWER(internal_reference) LIKE ?', [$like])
                ->orWhereRaw(self::referenceSearchExpression().' LIKE ?', [$like]);
        });
    }

    /**
     * Cross-database SQL expression for the Hi5Item reference.
     */
    public static function referenceSearchExpression(): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql' => "LOWER(CONCAT('Hi5Item', LPAD(products.id::text, 5, '0')))",
            'sqlite' => "LOWER('Hi5Item' || printf('%05d', products.id))",
            default => "LOWER(CONCAT('Hi5Item', LPAD(products.id, 5, '0')))",
        };
    }

    public function getIsLowStockAttribute(): bool
    {
        return $this->stock <= $this->reorder_level;
    }

    public function getStockValueAttribute(): float
    {
        return (float) $this->price * $this->stock;
    }

    public function getInternalReferenceAttribute(): string
    {
        $stored = $this->attributes['internal_reference'] ?? null;

        if (is_string($stored) && trim($stored) !== '') {
            return $stored;
        }

        return 'Hi5Item'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function sales(): BelongsToMany
    {
        return $this->belongsToMany(Sale::class, 'sale_items')
            ->withPivot(['quantity', 'unit_price', 'subtotal'])
            ->withTimestamps();
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
