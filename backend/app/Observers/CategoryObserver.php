<?php

namespace App\Observers;

use App\Models\Category;
use App\Services\Seo\RedirectService;
use App\Support\CacheVersion;

final class CategoryObserver
{
    public function saved(Category $category): void
    {
        if ($category->isDirty('slug')) {
            $oldSlug = $category->getOriginal('slug');
            if ($oldSlug && $oldSlug !== $category->slug) {
                app(RedirectService::class)->record("/category/{$oldSlug}", "/category/{$category->slug}");
            }
        }

        CacheVersion::bump('catalog');
    }

    public function deleted(Category $category): void
    {
        CacheVersion::bump('catalog');
    }

    public function restored(Category $category): void
    {
        CacheVersion::bump('catalog');
    }
}
