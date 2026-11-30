<?php

namespace App\Observers;

use App\Models\BlogPost;
use App\Support\CacheVersion;

final class BlogPostObserver
{
    public function saved(BlogPost $post): void
    {
        if ($post->isDirty('slug')) {
            $oldSlug = $post->getOriginal('slug');
            if ($oldSlug && $oldSlug !== $post->slug) {
                app(\App\Services\Seo\RedirectService::class)->record("/blog/{$oldSlug}", "/blog/{$post->slug}");
            }
        }

        CacheVersion::bump('content');
    }

    public function deleted(BlogPost $post): void
    {
        CacheVersion::bump('content');
    }

    public function restored(BlogPost $post): void
    {
        CacheVersion::bump('content');
    }
}
