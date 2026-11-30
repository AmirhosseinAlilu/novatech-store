<?php

namespace App\Http\Resources;

use App\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The public shape of a brand.
 *
 * `logo_path` is exposed as a bare disk-relative path and there is no
 * `logo_url`: Phase 4 ships no brand-logo upload, and building a URL from a
 * path would be assuming a public location the disk never promised
 * (docs/architecture/security.md). When a logo upload is added, it gets the
 * same treatment as ProductImageResource::url.
 *
 * @mixin Brand
 */
final class BrandResource extends JsonResource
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
            'description' => $this->whenHas('description'),
            'logo_path' => $this->whenHas('logo_path'),
            'website_url' => $this->whenHas('website_url'),
            'is_active' => $this->whenHas('is_active'),
            'sort_order' => $this->whenHas('sort_order'),
            'created_at' => $this->whenHas('created_at', fn () => $this->created_at?->toISOString()),
            'updated_at' => $this->whenHas('updated_at', fn () => $this->updated_at?->toISOString()),
        ];
    }
}
