<?php

namespace App\Http\Resources;

use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The caller's own review — what they see on /account/reviews.
 *
 * Adds the moderation fields the public shape hides: status, the reason
 * label (never the internal note), and the revision.
 *
 * @mixin Review
 */
final class OwnReviewResource extends JsonResource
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
            'status' => $this->status->value,
            'moderation_reason' => $this->moderation_reason
                ? ['code' => $this->moderation_reason, 'label' => \App\Enums\ModerationReason::tryFrom($this->moderation_reason)?->label() ?? $this->moderation_reason]
                : null,
            'revision' => $this->revision,
            'product' => [
                'name' => $this->product->name,
                'slug' => $this->product->slug,
                'image' => $this->product->primaryImage?->publicUrl(),
            ],
            'images' => $this->images->map(fn ($img): array => [
                'url' => $img->publicUrl(),
                'thumb_url' => $img->thumbUrl(),
                'width' => $img->width,
                'height' => $img->height,
            ])->values()->all(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
