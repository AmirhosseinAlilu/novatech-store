<?php

namespace App\Http\Resources\Blog;

use App\Models\BlogPost;
use App\Support\Text\PublicName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Storefront blog post card resource.
 *
 * @mixin BlogPost
 */
final class BlogPostCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'featured_image' => [
                'url' => $this->featuredImageUrl(),
                'alt' => $this->featured_image_alt,
            ],
            'category' => $this->category ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ] : null,
            'author' => $this->author ? PublicName::for($this->author) : 'Editorial Team',
            'published_at' => $this->published_at?->toISOString(),
            'reading_minutes' => $this->reading_minutes,
            'comments_count' => $this->comments_count,
            'tags' => $this->tags->map(fn ($tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'slug' => $tag->slug,
            ])->values()->all(),
        ];
    }
}
