<?php

namespace App\Observers;

use App\Models\ProductVariant;
use App\Services\Catalog\ProductAggregateService;
use App\Support\CacheVersion;

/**
 * Keep a product's denormalised listing columns in step with its variants.
 *
 * Any write to a variant — create, update, delete, restore — can change the
 * range the card shows or the facets the panel counts. The observer exists so
 * no caller has to remember to refresh: the aggregate service recomputes from
 * the variant set as it is now, and the cache version bumps so a stale
 * listing page cannot outlive the change.
 */
final class ProductVariantObserver
{
    public function __construct(
        private readonly ProductAggregateService $aggregates,
    ) {}

    public function saved(ProductVariant $variant): void
    {
        $this->refresh($variant);
    }

    public function deleted(ProductVariant $variant): void
    {
        $this->refresh($variant);
    }

    public function restored(ProductVariant $variant): void
    {
        $this->refresh($variant);
    }

    private function refresh(ProductVariant $variant): void
    {
        // Refresh the aggregates without touching the variant's own flags —
        // is_default and is_active belong to the variant, and an aggregate
        // write must never flip them back.
        $product = $variant->product()->withTrashed()->first();

        if ($product === null) {
            return;
        }

        $this->aggregates->refresh($product);
        CacheVersion::bump('catalog');
    }
}
