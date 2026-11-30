<?php

namespace App\Http\Resources;

use App\Models\Review;
use App\Support\Text\PublicName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The moderator's view of a review — the fields the public never sees.
 *
 * The internal moderation note is only here, in the admin resource; the
 * customer's own view shows the reason label and nothing else.
 *
 * @mixin Review
 */
final class AdminReviewResource extends JsonResource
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
            'author' => [
                'id' => $this->user->id,
                'display_name' => PublicName::for($this->user),
            ],
            'product' => [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'slug' => $this->product->slug,
            ],
            'moderation' => [
                'status' => $this->status->value,
                'reason' => $this->moderation_reason,
                'note' => $this->moderation_note,
                'moderated_by' => $this->moderator ? [
                    'id' => $this->moderator->id,
                    'display_name' => PublicName::for($this->moderator),
                ] : null,
                'moderated_at' => $this->moderated_at?->toISOString(),
            ],
            'images' => $this->images->map(fn ($img): array => [
                'url' => $img->publicUrl(),
                'thumb_url' => $img->thumbUrl(),
            ])->values()->all(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
