<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A coupon — a code that discounts the order.
 *
 * `type` is how the discount is figured: `percentage` off the eligible
 * lines' effective totals, or `fixed` USD cents capped by them. `value` is the
 * percent or the integer USD cents. `max_discount_amount` is the percentage type's own
 * ceiling.
 *
 * `min_order_amount` is compared with the cart's effective subtotal after
 * product discounts — the threshold is about what the customer would pay
 * before the coupon, not what it saves.
 *
 * `starts_at`/`expires_at` bound the usable window; `usage_limit` caps
 * storewide uses; `usage_limit_per_user` caps per-customer uses — both
 * count while a usage is reserved but not yet released.
 */
class Coupon extends Model
{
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
        'usage_limit_per_user',
        'is_active',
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
            'usage_limit_per_user' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Product, $this> */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'coupon_product');
    }

    /** @return BelongsToMany<Category, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'coupon_category');
    }

    /** @return HasMany<CouponUsage, $this> */
    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    /** @param  Builder<Coupon>  $query */
    public function scopeCode(Builder $query, string $code): Builder
    {
        return $query->whereRaw('UPPER(code) = ?', [mb_strtoupper($code)]);
    }

    /**
     * Whether the code is inside its usable window right now.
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
     * Whether this coupon restricts which products it applies to.
     */
    public function isRestricted(): bool
    {
        return $this->products()->exists() || $this->categories()->exists();
    }
}
