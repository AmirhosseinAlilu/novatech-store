<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of a product listing.
 *
 * Deliberately lighter than ProductResource: no description body, no variant
 * list, no gallery. A listing shows a card, and loading a full product per row
 * is how a catalog page becomes slow.
 *
 * `min_price_cents` / `max_price_cents` describe the product's active variants.
 * They come from the aggregate the listing query selected, so a page of rows
 * costs one query for prices, not one per row — see Product::minPriceCents().
 *
 * @mixin Product
 */
final class ProductListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'short_description' => $this->short_description,
            'is_featured' => $this->is_featured,
            'min_price_cents' => $this->minPriceCents(),
            'max_price_cents' => $this->maxPriceCents(),
            'brand' => new BrandResource($this->whenLoaded('brand')),
            'categories' => CategoryResource::collection($this->whenLoaded('categories')),
            'primary_image' => new ProductImageResource($this->whenLoaded('primaryImage')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
