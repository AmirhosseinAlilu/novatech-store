<?php

namespace App\Console\Commands\Search;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Search\SearchRun;
use App\Models\Search\SearchSynonym;
use App\Services\Search\BrandSearchDocumentBuilder;
use App\Services\Search\CategorySearchDocumentBuilder;
use App\Services\Search\MeiliClient;
use App\Services\Search\ProductSearchDocumentBuilder;
use App\Services\Search\SearchIndexNames;
use App\Services\Search\SearchSettingsBuilder;
use App\Services\Search\SynonymMapBuilder;
use Illuminate\Console\Command;
use Throwable;

final class SearchReindexCommand extends Command
{
    protected $signature = 'search:reindex
                            {--swap : Reindex using temporary index and atomic swap}
                            {--only=all : Restrict reindex to products, categories, brands or all}';

    protected $description = 'Reindex search indexes with zero-downtime atomic swap option';

    public function handle(
        MeiliClient $client,
        ProductSearchDocumentBuilder $productBuilder,
        CategorySearchDocumentBuilder $categoryBuilder,
        BrandSearchDocumentBuilder $brandBuilder
    ): int {
        $swap = (bool) $this->option('swap');
        $only = (string) $this->option('only');

        // Check if an existing reindex is running
        $activeRun = SearchRun::query()
            ->where('type', 'reindex')
            ->where('status', 'running')
            ->where('started_at', '>=', now()->subMinutes(30))
            ->first();

        if ($activeRun !== null) {
            $this->error('A search reindex is already in progress.');
            return 409;
        }

        $totalPublished = Product::query()->published()->count();

        $run = SearchRun::create([
            'type' => 'reindex',
            'status' => 'running',
            'docs_total' => $totalPublished,
            'docs_indexed' => 0,
            'started_at' => now(),
            'meta' => [
                'swap' => $swap,
                'only' => $only,
            ],
        ]);

        $tmpIndex = null;

        try {
            if ($only === 'all' || $only === 'products') {
                $liveIndex = SearchIndexNames::products();
                $targetIndex = $liveIndex;

                if ($swap) {
                    $tmpIndex = SearchIndexNames::temporary('products', time());
                    $client->createIndex($tmpIndex, 'id');
                    $targetIndex = $tmpIndex;
                } else {
                    try {
                        $client->createIndex($liveIndex, 'id');
                    } catch (Throwable) {
                        // Already exists
                    }
                }

                // Apply settings
                $synonyms = SynonymMapBuilder::build(SearchSynonym::query()->where('is_active', true)->get());
                $settings = SearchSettingsBuilder::build('products', $synonyms);
                $client->updateSettings($targetIndex, $settings);

                // Stream products in chunks
                $indexed = 0;
                Product::query()
                    ->published()
                    ->with(['variants', 'brand', 'categories', 'descriptiveValues'])
                    ->chunkById(500, function ($products) use ($client, $targetIndex, $productBuilder, &$indexed, $run): void {
                        $docs = $productBuilder->build($products);
                        $res = $client->addDocuments($targetIndex, $docs);
                        if (isset($res['taskUid'])) {
                            $client->waitForTask($res['taskUid'], 30000);
                        }
                        $indexed += count($docs);
                        $run->update(['docs_indexed' => $indexed]);
                    });

                // Verify count
                $stats = $client->stats($targetIndex);
                $meiliDocs = $stats['numberOfDocuments'] ?? 0;

                if ($meiliDocs !== $totalPublished) {
                    throw new \RuntimeException("Document count mismatch: Meilisearch indexed {$meiliDocs} but expected {$totalPublished} published products.");
                }

                // Atomic swap
                if ($swap) {
                    $res = $client->swapIndexes([['indexes' => [$liveIndex, $tmpIndex]]]);
                    if (isset($res['taskUid'])) {
                        $client->waitForTask($res['taskUid'], 30000);
                    }
                    $client->deleteIndex($tmpIndex);
                    $tmpIndex = null;
                }
            }

            $run->update([
                'status' => 'succeeded',
                'docs_indexed' => $run->docs_total,
                'finished_at' => now(),
            ]);

            $this->info("Reindex completed successfully. Total indexed: {$run->docs_total}");
            return self::SUCCESS;
        } catch (Throwable $e) {
            $errorMsg = $client->redact($e->getMessage());

            if ($tmpIndex !== null) {
                try {
                    $client->deleteIndex($tmpIndex);
                } catch (Throwable) {
                    // Ignore tmp delete cleanup error
                }
            }

            $run->update([
                'status' => 'failed',
                'error' => $errorMsg,
                'finished_at' => now(),
            ]);

            $this->error("Reindex failed: {$errorMsg}");
            return self::FAILURE;
        }
    }
}
