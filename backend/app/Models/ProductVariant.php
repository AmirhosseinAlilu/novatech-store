<?php

namespace App\Models;

use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The sellable unit. ADR-004: the SKU is the variant.
 *
 * Prices are integer USD cents (ADR-005) — there is no float or decimal
 * anywhere in the money path.
 *
 * `stock` is the physical count; `reserved` is what unpaid orders hold;
 * `available = stock − reserved` is the only answer to "can this be bought".
 * Every movement goes through InventoryService and lands in the
 * `inventory_transactions` ledger — code that writes `stock` or `reserved`
 * directly is a bug.
 *
 * `sku` is unique across the table including soft-deleted rows: a deleted SKU
 * stays reserved, because a historical order may still reference it.
 */
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'product_id',
        'sku',
        'barcode',
        'name',
        'price_cents',
        'compare_price_cents',
        'is_default',
        'is_active',
        'stock',
        'reserved',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'price_cents' => 'integer',
            'compare_price_cents' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'stock' => 'integer',
            'reserved' => 'integer',
        ];
    }

    /**
     * How much of this variant can still be sold.
     *
     * `stock` is what exists; `reserved` is what unpaid orders hold;
     * `available` is the difference, never negative.
     */
    public function availableStock(): int
    {
        return max(0, ($this->stock ?? 0) - ($this->reserved ?? 0));
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The concrete values that make this variant different from its siblings —
     * one per declared axis. Only `variant` attributes' values may be attached;
     * the Action enforces that, since it is a cross-table rule.
     *
     * @return BelongsToMany<AttributeValue, $this>
     */
    public function attributeValues(): BelongsToMany
    {
        return $this->belongsToMany(AttributeValue::class, 'variant_attribute_values');
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'variant_id');
    }

    /** @param  Builder<ProductVariant>  $query */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
