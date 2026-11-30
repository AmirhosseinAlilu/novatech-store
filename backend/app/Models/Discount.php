<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A discount campaign — the promotional counterpart to a coupon.
 *
 * `type` mirrors the coupon contract: `percentage` off eligible lines' totals
 * or `fixed` USD cents capped by them. `value` is the percent or the integer USD cents;
 * `max_discount_amount` is the percentage type's ceiling.
 *
 * `code` is nullable — an automatic campaign needs none, a keyed campaign
 * carries one. `usage_count` is the consumed half of `usage_limit` and moves
 * inside the same transaction that applies the discount.
 */
class Discount extends Model
{
    use HasFactory;

    public const TYPE_PERCENTAGE = 'percentage';
    public const TYPE_FIXED = 'fixed';

    /** @var list<string> */
    protected $fillable = [
        'code',
        'type',
        'value',
        'min_order_amount',
        'max_discount_amount',
        'starts_at',
        'expires_at',
        'usage_limit',
        'usage_count',
        'is_active',
        'created_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'min_order_amount' => 'integer',
            'max_discount_amount' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'usage_limit' => 'integer',
            'usage_count' => 'integer',
            'is_active' => 'boolean',
            'created_by' => 'integer',
        ];
    }

    /** @return HasMany<DiscountItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DiscountItem::class);
    }

    /**
     * Whether the window is open right now.
     */
    public function isWithinWindow(): bool
    {
        $now = now();

        if ($this->starts_at !== null && $now->lt($this->starts_at)) {
            return false;
        }

        if ($this->expires_at !== null && $now->gte($this->expires_at)) {
            return false;
        }

        return true;
    }

    /**
     * How many uses remain before the cap — null when there is no cap.
     */
    public function remainingUses(): ?int
    {
        return $this->usage_limit === null
            ? null
            : max(0, $this->usage_limit - $this->usage_count);
    }
}
