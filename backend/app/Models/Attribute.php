<?php

namespace App\Models;

use App\Enums\AttributeType;
use Database\Factories\AttributeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A reusable attribute definition: Colour, Size, Storage capacity, Material.
 *
 * One dictionary serves both jobs. `type` decides which one a definition does —
 * a `variant` attribute splits a product into SKUs, a `descriptive` one
 * describes the product without splitting it (see App\Enums\AttributeType).
 * Values live in attribute_values; nothing about a product is stored here.
 *
 * Note for anyone editing this file: do NOT import
 * Illuminate\Database\Eloquent\Casts\Attribute. The simple class name collides
 * with this model, and a model that needs that cast helper must alias one.
 */
class Attribute extends Model
{
    /** @use HasFactory<AttributeFactory> */
    use HasFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'slug',
        'type',
        'unit',
        'is_filterable',
        'filter_type',
        'filter_sort_order',
        'sort_order',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => AttributeType::class,
            'is_filterable' => 'boolean',
            'filter_sort_order' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** @return HasMany<AttributeValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(AttributeValue::class);
    }

    /**
     * The products that vary along this attribute.
     *
     * The table is named explicitly: Eloquent would guess `attribute_product`
     * from the alphabetical default, but the migration creates
     * `product_attribute`, which reads better and matches the rest of the
     * catalog's naming.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_attribute');
    }

    /** @param  Builder<Attribute>  $query */
    public function scopeVariant(Builder $query): Builder
    {
        return $query->where('type', AttributeType::Variant);
    }

    /** @param  Builder<Attribute>  $query */
    public function scopeDescriptive(Builder $query): Builder
    {
        return $query->where('type', AttributeType::Descriptive);
    }

    public function isVariantDefining(): bool
    {
        return $this->type === AttributeType::Variant;
    }
}
