<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryDocument extends Model
{
    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_DELIVERY = 'delivery';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_READY = 'ready';

    public const STATUS_DONE = 'done';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'type',
        'reference',
        'supplier_id',
        'customer_id',
        'partner_name',
        'operation_type',
        'scheduled_date',
        'source_document',
        'status',
        'validated_at',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'validated_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryDocumentItem::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_READY => 'Ready',
            self::STATUS_DONE => 'Done',
            self::STATUS_CANCELLED => 'Cancelled',
            default => 'Draft',
        };
    }

    public function getStatusToneAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_READY => 'warning',
            self::STATUS_DONE => 'success',
            self::STATUS_CANCELLED => 'danger',
            default => 'muted',
        };
    }

    public function getIsEditableAttribute(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_READY], true);
    }

    public function getPartnerLabelAttribute(): string
    {
        return $this->type === self::TYPE_RECEIPT ? 'Receive From' : 'Delivery Address / Customer';
    }
}
