<?php

namespace App\Http\Resources;

use App\Models\Question;
use App\Support\Text\PublicName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The caller's own question — what they see on /account/questions.
 *
 * Adds the moderation fields the public shape hides: status, the reason
 * label (never the internal note), and whether anyone has answered yet.
 *
 * @mixin Question
 */
final class OwnQuestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'status' => $this->status->value,
            'moderation_reason' => $this->moderation_reason
                ? ['code' => $this->moderation_reason, 'label' => \App\Enums\ModerationReason::tryFrom($this->moderation_reason)?->label() ?? $this->moderation_reason]
                : null,
            'product' => [
                'name' => $this->product->name,
                'slug' => $this->product->slug,
                'image' => $this->product->primaryImage?->publicUrl(),
            ],
            'answered' => $this->answered_at !== null,
            'answers' => $this->answers->map(fn ($a): array => [
                'id' => $a->id,
                'body' => $a->body,
                'answered_by' => 'store',
                'created_at' => $a->created_at?->toISOString(),
            ])->values()->all(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
