<?php

namespace App\Models;

use Database\Factories\AttributeValueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One allowed value of an attribute: Red for Colour, M for Size.
 *
 * The value belongs to exactly one attribute, and its uniqueness is scoped to
 * that attribute — "M" may exist under both Size and a T-shirt fit attribute
 * without colliding, but cannot be defined twice under the same attribute.
 *
 * There is no soft delete here. The dictionary is configuration, not history;
 * removing a value is a real delete, and the pivots that assign it to a variant
 * or a product use ON DELETE RESTRICT so a value still in use cannot be removed.
 */
class AttributeValue extends Model
{
    /** @use HasFactory<AttributeValueFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'attribute_id',
        'value',
        'color_hex',
        'slug',
        'sort_order',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'attribute_id' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Attribute, $this> */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }

    /**
     * The variants this value defines. Only meaningful for a value whose
     * attribute is a `variant` attribute.
     *
     * @return BelongsToMany<ProductVariant, $this>
     */
    public function variants(): BelongsToMany
    {
        return $this->belongsToMany(ProductVariant::class, 'variant_attribute_values');
    }

    /**
     * The products that carry this value as a descriptive spec. Only meaningful
     * for a value whose attribute is a `descriptive` attribute.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_attribute_values');
    }
}
