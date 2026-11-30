<?php

namespace App\Http\Resources;

use App\DTOs\SeoData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Transforms SeoData DTO or arrays into the standardized SEO payload.
 *
 * @mixin SeoData
 */
final class SeoDataResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->resource instanceof SeoData) {
            return $this->resource->toArray();
        }

        return (array) $this->resource;
    }
}
