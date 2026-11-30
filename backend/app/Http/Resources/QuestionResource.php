<?php

namespace App\Http\Resources;

use App\Models\Question;
use App\Support\Text\PublicName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The public shape of one question — what a customer sees on the product
 * page. The author is a `display_name` only; the staff member who answered
 * is never exposed, only "store".
 *
 * @mixin Question
 */
final class QuestionResource extends JsonResource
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
                'display_name' => PublicName::for($this->user),
            ],
            'created_at' => $this->created_at?->toISOString(),
            'answers' => $this->answers->map(fn ($answer): array => [
                'id' => $answer->id,
                'body' => $answer->body,
                'answered_by' => 'store',
                'created_at' => $answer->created_at?->toISOString(),
            ])->values()->all(),
        ];
    }
}
