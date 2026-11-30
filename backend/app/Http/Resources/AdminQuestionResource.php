<?php

namespace App\Http\Resources;

use App\Models\Question;
use App\Support\Text\PublicName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The moderator's view of a question — the fields the public never sees.
 *
 * @mixin Question
 */
final class AdminQuestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => [
                'id' => $this->user->id,
                'display_name' => PublicName::for($this->user),
            ],
            'product' => [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'slug' => $this->product->slug,
            ],
            'status' => $this->status->value,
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
            'answered_at' => $this->answered_at?->toISOString(),
            'answers' => $this->answers->map(fn ($a): array => [
                'id' => $a->id,
                'body' => $a->body,
                'answered_by' => 'store',
                'created_at' => $a->created_at?->toISOString(),
            ])->values()->all(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
