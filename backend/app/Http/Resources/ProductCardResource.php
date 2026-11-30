<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * One row of a product listing — the card a customer actually sees.
 *
 * Deliberately lighter than ProductDetailResource: no description body, no
 * variant list, no gallery. What it carries is what a card needs to render and
 * nothing else, because a page of these is what the listing returns.
 *
 * The price block comes from the denormalised columns Phase 5 added — the
 * listing reads min_price_cents like any other column, so a sorted page costs
 * an index scan rather than a per-row subquery. `has_range` is the card's
 * hint that "from X" should not be rendered as "X to X".
 *
 * @mixin Product
 */
final class ProductCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $min = $this->min_price_cents;
        $max = $this->max_price_cents;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'short_description' => $this->short_description,
            'primary_image' => new ProductImageResource($this->whenLoaded('primaryImage')),
            'brand' => new BrandResource($this->whenLoaded('brand')),
            'category' => new CategoryResource(
                $this->whenLoaded('categories') instanceof Collection
                    ? $this->whenLoaded('categories')->first()
                    : null
            ),
            'price' => [
                'min_cents' => $min,
                'max_cents' => $max,
                'compare_at_min_cents' => $this->compare_at_min_cents,
                'discount_percent' => $this->max_discount_percent,
                'has_range' => $min !== null && $max !== null && $min !== $max,
            ],
            'rating' => [
                'average' => $this->rating_avg === null ? null : $this->rating_avg / 10,
                'count' => $this->rating_count ?? 0,
            ],
            'in_stock' => $this->is_in_stock,
            'default_variant_id' => $this->default_variant_id,
        ];
    }
}
