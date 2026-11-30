<?php

namespace App\Observers;

use App\Models\BlogCategory;
use App\Services\Seo\RedirectService;
use App\Support\CacheVersion;

final class BlogCategoryObserver
{
    public function saved(BlogCategory $category): void
    {
        if ($category->isDirty('slug')) {
            $oldSlug = $category->getOriginal('slug');
            if ($oldSlug && $oldSlug !== $category->slug) {
                app(RedirectService::class)->record("/blog/category/{$oldSlug}", "/blog/category/{$category->slug}");
            }
        }

        CacheVersion::bump('content');
    }

    public function deleted(BlogCategory $category): void
    {
        CacheVersion::bump('content');
    }
}
