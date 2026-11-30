<?php

namespace App\Http\Resources\Admin;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the admin product listing.
 *
 * Unlike the public `ProductListResource`, this row is honest about state:
 * `status`, total stock and variant count are exactly what a product manager
 * scans a table for. It still stays lighter than `ProductResource` — no
 * description body, no gallery — because a listing row should not pay for
 * detail it never renders.
 *
 * `total_stock` and `variants_count` come from aggregates selected by the
 * listing query (`withSum`/`withCount`), so a page costs the same number of
 * queries regardless of row count.
 *
 * @mixin Product
 */
final class AdminProductListResource extends JsonResource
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
            'status' => $this->status->value,
            'is_featured' => $this->is_featured,
            'min_price_cents' => $this->minPriceCents(),
            'max_price_cents' => $this->maxPriceCents(),
            'variants_count' => $this->whenCounted('variants'),
            'total_stock' => $this->variants_sum_stock ?? 0,
            'brand' => new \App\Http\Resources\BrandResource($this->whenLoaded('brand')),
            'categories' => \App\Http\Resources\CategoryResource::collection($this->whenLoaded('categories')),
            'primary_image' => new \App\Http\Resources\ProductImageResource($this->whenLoaded('primaryImage')),
            'published_at' => $this->published_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
