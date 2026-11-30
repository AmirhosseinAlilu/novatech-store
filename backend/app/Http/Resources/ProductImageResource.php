<?php

namespace App\Http\Resources;

use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The shape of a product image, on both the public and the admin side.
 *
 * `url` is whatever the configured disk says the file is reachable at, or null
 * when that disk has no public URL. It is never assembled from the storage key
 * by hand — a key is not a URL, and a private disk must produce null rather
 * than a plausible link that 404s (docs/architecture/security.md).
 *
 * The storage key (`path`) and the disk name are deliberately absent. A client
 * addresses an image by the URL it is given; where this server keeps the bytes,
 * and on which disk, is an implementation detail of this deployment that no
 * caller has any use for — and one that would let a client start constructing
 * locations of its own. Nothing in the payload is a server filesystem path.
 *
 * @mixin ProductImage
 */
final class ProductImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'variant_id' => $this->variant_id,
            'url' => $this->publicUrl(),
            'alt_text' => $this->alt_text,
            'mime' => $this->mime,
            'width' => $this->width,
            'height' => $this->height,
            'size_bytes' => $this->size_bytes,
            'position' => $this->position,
            'is_primary' => $this->is_primary,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
