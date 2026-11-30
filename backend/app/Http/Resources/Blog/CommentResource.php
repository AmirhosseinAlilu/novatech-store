<?php

namespace App\Http\Resources\Blog;

use App\Models\Comment;
use App\Support\Text\PublicName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public comment on a blog post. Author details are privacy-preserved.
 *
 * @mixin Comment
 */
final class CommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->user ? PublicName::for($this->user) : 'Customer',
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
