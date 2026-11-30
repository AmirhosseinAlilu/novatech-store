<?php

namespace App\Http\Resources\Admin\Blog;

use App\Models\Comment;
use App\Support\Text\PublicName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin view of comments moderation queue.
 *
 * @mixin Comment
 */
final class AdminCommentResource extends JsonResource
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
            'rejection_reason' => $this->rejection_reason,
            'post' => $this->post ? [
                'id' => $this->post->id,
                'title' => $this->post->title,
                'slug' => $this->post->slug,
            ] : null,
            'user' => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'public_name' => PublicName::for($this->user),
            ] : null,
            'moderator' => $this->moderator ? [
                'id' => $this->moderator->id,
                'name' => $this->moderator->name,
            ] : null,
            'moderated_at' => $this->moderated_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'allowed_actions' => [
                'approve' => $this->status !== 'approved',
                'reject' => $this->status !== 'rejected',
                'delete' => true,
            ],
        ];
    }
}
