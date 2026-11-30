<?php

namespace App\Http\Resources\Blog;

use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Customer's own comment view inside their account panel.
 *
 * @mixin Comment
 */
final class AccountCommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'status' => $this->status,
            'rejection_reason' => $this->status === 'rejected' ? $this->rejection_reason : null,
            'created_at' => $this->created_at?->toISOString(),
            'post' => $this->post ? [
                'id' => $this->post->id,
                'title' => $this->post->title,
                'slug' => $this->post->slug,
            ] : null,
        ];
    }
}
