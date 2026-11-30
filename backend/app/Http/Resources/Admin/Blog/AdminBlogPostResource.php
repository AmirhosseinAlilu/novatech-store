<?php

namespace App\Http\Resources\Admin\Blog;

use App\Models\BlogPost;
use App\Support\Text\PublicName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin view of blog post with full management metadata and allowed_actions.
 *
 * @mixin BlogPost
 */
final class AdminBlogPostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isTrashed = $this->trashed();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'blocks' => $this->blocks ?? [],
            'status' => $this->status,
            'published_at' => $this->published_at?->toISOString(),
            'reading_minutes' => $this->reading_minutes,
            'featured_image' => [
                'path' => $this->featured_image_path,
                'url' => $this->featuredImageUrl(),
                'alt' => $this->featured_image_alt,
            ],
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'og_image_path' => $this->og_image_path,
            'og_image_url' => $this->ogImageUrl(),
            'comments_enabled' => (bool) $this->comments_enabled,
            'comments_count' => $this->comments_count,
            'category' => $this->category ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ] : null,
            'author' => $this->author ? [
                'id' => $this->author->id,
                'name' => $this->author->name,
                'public_name' => PublicName::for($this->author),
            ] : null,
            'tags' => $this->tags->map(fn ($tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'slug' => $tag->slug,
            ])->values()->all(),
            'is_trashed' => $isTrashed,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'allowed_actions' => [
                'edit' => ! $isTrashed,
                'delete' => ! $isTrashed,
                'restore' => $isTrashed,
                'publish' => ! $isTrashed && $this->status === 'draft',
                'unpublish' => ! $isTrashed && $this->status === 'published',
            ],
        ];
    }
}
