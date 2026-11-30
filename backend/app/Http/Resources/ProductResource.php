<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A whole product: the storefront detail page, and the body an admin write
 * returns.
 *
 * `variants` is the important part — the variant is the sellable unit
 * (ADR-004), so a product without them is not yet purchasable, and each variant
 * carries its own SKU and its own integer-cent prices.
 *
 * `status` is present for the admin's sake. On a public response it is always
 * `active`, because a draft or archived product is never served: the query
 * excludes it and its detail URL answers 404 rather than leaking that the slug
 * exists.
 *
 * `attributes` is the list of axes this product varies along; the concrete
 * values are on each variant. `descriptive_values` is the separate set of
 * product-level specs that never define a variant.
 *
 * @mixin Product
 */
final class ProductResource extends JsonResource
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
            'description' => $this->description,
            'status' => $this->status->value,
            'is_featured' => $this->is_featured,
            'min_price_cents' => $this->minPriceCents(),
            'max_price_cents' => $this->maxPriceCents(),
            'brand' => new BrandResource($this->whenLoaded('brand')),
            'categories' => CategoryResource::collection($this->whenLoaded('categories')),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'images' => ProductImageResource::collection($this->whenLoaded('images')),
            'attributes' => AttributeResource::collection($this->whenLoaded('attributes')),
            'descriptive_values' => AttributeValueResource::collection($this->whenLoaded('descriptiveValues')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
