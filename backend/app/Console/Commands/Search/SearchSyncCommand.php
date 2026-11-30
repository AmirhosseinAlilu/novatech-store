<?php

namespace App\Console\Commands\Search;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Search\SearchIndexOutbox;
use App\Models\Search\SearchSynonym;
use App\Services\Alerts\AlertNotifier;
use App\Services\Search\BrandSearchDocumentBuilder;
use App\Services\Search\CategorySearchDocumentBuilder;
use App\Services\Search\MeiliClient;
use App\Services\Search\ProductSearchDocumentBuilder;
use App\Services\Search\SearchIndexNames;
use App\Services\Search\SearchSettingsBuilder;
use App\Services\Search\SynonymMapBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SearchSyncCommand extends Command
{
    protected $signature = 'search:sync';
    protected $description = 'Process search indexing outbox and sync changes to Meilisearch';

    public function handle(
        MeiliClient $client,
        ProductSearchDocumentBuilder $productBuilder,
        CategorySearchDocumentBuilder $categoryBuilder,
        BrandSearchDocumentBuilder $brandBuilder
    ): int {
        $batchSize = (int) config('search.outbox.batch', 500);
        $leaseSeconds = (int) config('search.outbox.lease_seconds', 120);
        $now = now();
        $lockedUntil = $now->copy()->addSeconds($leaseSeconds);

        // 1. Claim eligible rows using lease lock
        $claimedRows = DB::transaction(function () use ($batchSize, $now, $lockedUntil) {
            $rows = DB::table('search_index_outbox')
                ->where('available_at', '<=', $now)
                ->where(function ($q) use ($now) {
                    $q->whereNull('locked_until')->orWhere('locked_until', '<=', $now);
                })
                ->where('attempts', '<', 8)
                ->orderBy('available_at')
                ->limit($batchSize)
                ->lockForUpdate()
                ->get();

            if ($rows->isNotEmpty()) {
                DB::table('search_index_outbox')
                    ->whereIn('id', $rows->pluck('id'))
                    ->update(['locked_until' => $lockedUntil]);
            }

            return $rows;
        });

        if ($claimedRows->isEmpty()) {
            return self::SUCCESS;
        }

        $succeededRowIds = [];
        $failedRows = [];

        try {
            // Group operations
            $productUpserts = [];
            $productDeletes = [];
            $categoryUpserts = [];
            $categoryDeletes = [];
            $brandUpserts = [];
            $brandDeletes = [];
            $syncSettings = false;

            foreach ($claimedRows as $row) {
                if ($row->entity === 'product') {
                    if ($row->op === 'delete') {
                        $productDeletes[] = $row->entity_id;
                    } else {
                        $productUpserts[] = $row->entity_id;
                    }
                } elseif ($row->entity === 'category') {
                    if ($row->op === 'delete') {
                        $categoryDeletes[] = $row->entity_id;
                    } else {
                        $categoryUpserts[] = $row->entity_id;
                    }
                } elseif ($row->entity === 'brand') {
                    if ($row->op === 'delete') {
                        $brandDeletes[] = $row->entity_id;
                    } else {
                        $brandUpserts[] = $row->entity_id;
                    }
                } elseif ($row->entity === 'settings') {
                    $syncSettings = true;
                }
            }

            // A. Process Products
            if (! empty($productUpserts)) {
                $products = Product::query()
                    ->whereIn('id', $productUpserts)
                    ->with(['variants', 'brand', 'categories', 'descriptiveValues'])
                    ->get();

                $foundIds = [];
                $docs = [];

                foreach ($products as $p) {
                    $foundIds[] = $p->id;
                    if ($p->isPublished()) {
                        $docs[] = $productBuilder->buildOne($p);
                    } else {
                        $productDeletes[] = $p->id;
                    }
                }

                // Missing products treated as deleted
                $missingIds = array_diff($productUpserts, $foundIds);
                foreach ($missingIds as $mId) {
                    $productDeletes[] = $mId;
                }

                if (! empty($docs)) {
                    $res = $client->addDocuments(SearchIndexNames::products(), $docs);
                    if (isset($res['taskUid'])) {
                        $client->waitForTask($res['taskUid'], 30000);
                    }
                }
            }

            if (! empty($productDeletes)) {
                $delIds = array_values(array_unique(array_filter($productDeletes)));
                if (! empty($delIds)) {
                    $res = $client->deleteDocuments(SearchIndexNames::products(), $delIds);
                    if (isset($res['taskUid'])) {
                        $client->waitForTask($res['taskUid'], 30000);
                    }
                }
            }

            // B. Process Categories
            if (! empty($categoryUpserts)) {
                $categories = Category::query()->whereIn('id', $categoryUpserts)->get();
                $catDocs = $categoryBuilder->build($categories);
                if (! empty($catDocs)) {
                    $client->addDocuments(SearchIndexNames::categories(), $catDocs);
                }
            }
            if (! empty($categoryDeletes)) {
                $client->deleteDocuments(SearchIndexNames::categories(), array_values(array_unique($categoryDeletes)));
            }

            // C. Process Brands
            if (! empty($brandUpserts)) {
                $brands = Brand::query()->whereIn('id', $brandUpserts)->get();
                $brandDocs = $brandBuilder->build($brands);
                if (! empty($brandDocs)) {
                    $client->addDocuments(SearchIndexNames::brands(), $brandDocs);
                }
            }
            if (! empty($brandDeletes)) {
                $client->deleteDocuments(SearchIndexNames::brands(), array_values(array_unique($brandDeletes)));
            }

            // D. Process Settings & Synonyms
            if ($syncSettings) {
                $activeSynonyms = SearchSynonym::query()->where('is_active', true)->get();
                $synonymMap = SynonymMapBuilder::build($activeSynonyms);
                $settings = SearchSettingsBuilder::build('products', $synonymMap);
                $client->updateSettings(SearchIndexNames::products(), $settings);
            }

            // Compare-and-delete completed rows
            foreach ($claimedRows as $row) {
                DB::table('search_index_outbox')
                    ->where('id', $row->id)
                    ->where('updated_at', $row->updated_at)
                    ->delete();
            }

            $this->info("Successfully synced " . count($claimedRows) . " outbox operations.");
            return self::SUCCESS;
        } catch (Throwable $e) {
            $errorMsg = mb_substr($client->redact($e->getMessage()), 0, 300);

            foreach ($claimedRows as $row) {
                $attempts = $row->attempts + 1;
                $backoffMinutes = match ($attempts) {
                    1 => 1,
                    2 => 5,
                    3 => 30,
                    default => 120,
                };

                if ($attempts >= 8) {
                    DB::table('search_index_outbox')
                        ->where('id', $row->id)
                        ->update([
                            'attempts' => 8,
                            'locked_until' => null,
                            'last_error' => $errorMsg,
                            'updated_at' => now(),
                        ]);

                    // Alert on parked item
                    AlertNotifier::notify(
                        'search_outbox_parked',
                        "Search outbox item {$row->id} ({$row->entity}:{$row->entity_id}) parked permanently after 8 attempts: {$errorMsg}"
                    );
                } else {
                    DB::table('search_index_outbox')
                        ->where('id', $row->id)
                        ->update([
                            'attempts' => $attempts,
                            'available_at' => now()->addMinutes($backoffMinutes),
                            'locked_until' => null,
                            'last_error' => $errorMsg,
                            'updated_at' => now(),
                        ]);
                }
            }

            $this->error("Search sync failed: {$errorMsg}");
            return self::FAILURE;
        }
    }
}
