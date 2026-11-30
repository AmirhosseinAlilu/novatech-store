<?php

namespace App\Observers;

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Services\Catalog\ProductAggregateService;
use App\Support\CacheVersion;
use Illuminate\Support\Carbon;

/**
 * Keep a product's published_at and aggregates honest across its own writes.
 *
 * published_at is "when did it first go live", not "when was it last saved" —
 * a product that publishes, archives, and re-publishes keeps its original
 * launch date, because the listing's `newest` sort is a merchandising signal
 * and re-sorting it every edit would make "newest" mean "recently touched".
 */
final class ProductObserver
{
    public function __construct(
        private readonly ProductAggregateService $aggregates,
    ) {}

    public function saved(Product $product): void
    {
        // First save reaching `active` gets its launch date; every other save
        // keeps whatever is already there. The timestamp is written through
        // saveQuietly so this hook cannot recurse on itself.
        if ($product->status === ProductStatus::Active && $product->published_at === null) {
            $product->published_at = Carbon::now();
            $product->saveQuietly();
        }

        if ($product->isDirty('slug')) {
            $oldSlug = $product->getOriginal('slug');
            if ($oldSlug && $oldSlug !== $product->slug) {
                app(\App\Services\Seo\RedirectService::class)->record("/products/{$oldSlug}", "/products/{$product->slug}");
            }
        }

        CacheVersion::bump('catalog');
    }

    public function deleted(Product $product): void
    {
        CacheVersion::bump('catalog');
    }

    public function restored(Product $product): void
    {
        CacheVersion::bump('catalog');
    }
}
