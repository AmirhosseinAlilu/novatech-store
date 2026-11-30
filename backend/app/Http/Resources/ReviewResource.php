<?php

namespace App\Http\Resources;

use App\Models\Review;
use App\Support\Text\PublicName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The public shape of one review — what a customer sees on the product
 * page. The author's `display_name` is the only identity the API gives up:
 * never an id, an email, a phone, or a full name.
 *
 * @mixin Review
 */
final class ReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            'is_verified_purchase' => $this->is_verified_purchase,
            'author' => [
                'display_name' => PublicName::for($this->user),
            ],
            'images' => $this->images->map(fn ($img): array => [
                'url' => $img->publicUrl(),
                'thumb_url' => $img->thumbUrl(),
                'width' => $img->width,
                'height' => $img->height,
            ])->values()->all(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
