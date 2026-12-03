<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_number',
        'user_id',
        'customer_name',
        'note',
        'subtotal',
        'discount',
        'total',
        'cash_amount',
        'change_amount',
        'payment_method',
        'status',
        'refunded_total',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'cash_amount' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'refunded_total' => 'decimal:2',
        ];
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'partially_refunded' => 'Partially Refunded',
            'refunded' => 'Refunded',
            default => 'Paid',
        };
    }

    public function getStatusToneAttribute(): string
    {
        return match ($this->status) {
            'partially_refunded' => 'warning',
            'refunded' => 'danger',
            default => 'success',
        };
    }

    public function getTotalItemsAttribute(): float
    {
        return round((float) $this->items()->sum('quantity'), 2);
    }
}
