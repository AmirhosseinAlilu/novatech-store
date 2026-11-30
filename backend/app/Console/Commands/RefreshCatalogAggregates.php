<?php

namespace App\Console\Commands;

use App\Services\Catalog\ProductAggregateService;
use Illuminate\Console\Command;

/**
 * Backfill the denormalised listing columns.
 *
 * `catalog:refresh-aggregates` — chunked, idempotent, safe to re-run. The
 * service reads each product's variants and writes the resulting columns, so
 * a second pass produces the same values and the only cost is the scan itself.
 * Run after seeding, after a data migration, or any time the variant rows were
 * written by a path that skipped the observer.
 */
final class RefreshCatalogAggregates extends Command
{
    /** @var string */
    protected $signature = 'catalog:refresh-aggregates {--chunk=200 : products per chunk}';

    /** @var string */
    protected $description = 'Recompute the denormalised price/stock/rating columns on products';

    public function handle(ProductAggregateService $aggregates): int
    {
        $chunk = max(1, (int) $this->option('chunk'));
        $refreshed = $aggregates->refreshAll($chunk);

        $this->info("Refreshed {$refreshed} products.");

        return self::SUCCESS;
    }
}
