<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A shipping option — standard post, express, courier.
 *
 * `base_cost` is the flat fee in integer USD cents; `free_over` is the subtotal threshold
 * after which it costs nothing, or null when the method is never free. The
 * ETA range is informational for the checkout's "arrives in N days" label.
 *
 * Province/region restriction is a pivot: a method restricted to specific regions
 * names them here, and a method with no rows is available everywhere — the
 * empty set is the "no restriction" signal.
 */
class ShippingMethod extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'code',
        'name',
        'description',
        'base_cost',
        'free_over',
        'estimated_days_min',
        'estimated_days_max',
        'is_active',
        'sort_order',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'base_cost' => 'integer',
            'free_over' => 'integer',
            'estimated_days_min' => 'integer',
            'estimated_days_max' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsToMany<Province, $this> */
    public function provinces(): BelongsToMany
    {
        return $this->belongsToMany(Province::class, 'province_shipping_method');
    }

    /** @param  Builder<ShippingMethod>  $query */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Whether this method serves a province — no restriction rows means
     * everywhere.
     */
    public function availableFor(int $provinceId): bool
    {
        $restricted = $this->provinces()->exists();

        if (! $restricted) {
            return true;
        }

        return $this->provinces()->where('provinces.id', $provinceId)->exists();
    }

    /**
     * The cost for a given order subtotal — free above free_over.
     */
    public function costFor(int $subtotalAfterDiscounts): int
    {
        if ($this->free_over !== null && $subtotalAfterDiscounts >= $this->free_over) {
            return 0;
        }

        return (int) $this->base_cost;
    }
}
