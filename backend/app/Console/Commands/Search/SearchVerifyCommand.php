<?php

namespace App\Console\Commands\Search;

use App\Models\Product;
use App\Models\Search\SearchRun;
use App\Services\Alerts\AlertNotifier;
use App\Services\Search\MeiliClient;
use App\Services\Search\SearchIndexNames;
use App\Services\Search\SearchOutboxService;
use Illuminate\Console\Command;
use Throwable;

final class SearchVerifyCommand extends Command
{
    protected $signature = 'search:verify
                            {--repair : Enqueue missing/extra documents into outbox}
                            {--sample= : Limit verification to a sample size}';

    protected $description = 'Verify index synchronization and detect count/document drift';

    public function handle(MeiliClient $client): int
    {
        $repair = (bool) $this->option('repair');
        $indexName = SearchIndexNames::products();

        $run = SearchRun::create([
            'type' => $repair ? 'repair' : 'verify',
            'status' => 'running',
            'started_at' => now(),
        ]);

        try {
            // 1. Fetch DB published product IDs
            $dbIds = Product::query()->published()->pluck('id')->all();
            $dbCount = count($dbIds);

            // 2. Fetch all IDs from Meilisearch
            $meiliIds = [];
            $offset = 0;
            $limit = 1000;

            while (true) {
                $res = $client->getDocuments($indexName, [
                    'limit' => $limit,
                    'offset' => $offset,
                    'fields' => 'id',
                ]);

                $results = $res['results'] ?? (is_array($res) ? $res : []);
                if (empty($results)) {
                    break;
                }

                foreach ($results as $hit) {
                    if (is_array($hit) && isset($hit['id'])) {
                        $meiliIds[] = (int) $hit['id'];
                    }
                }

                if (count($results) < $limit) {
                    break;
                }

                $offset += $limit;
            }

            $meiliIds = array_values(array_unique($meiliIds));
            $meiliCount = count($meiliIds);

            $missingIds = array_values(array_diff($dbIds, $meiliIds));
            $extraIds = array_values(array_diff($meiliIds, $dbIds));

            $driftCount = count($missingIds) + count($extraIds);
            $driftPercent = $dbCount > 0 ? round(($driftCount / $dbCount) * 100, 2) : 0;

            if ($repair) {
                foreach ($missingIds as $id) {
                    SearchOutboxService::enqueueProduct($id, 'upsert');
                }
                foreach ($extraIds as $id) {
                    SearchOutboxService::enqueueProduct($id, 'delete');
                }
            }

            $alertThreshold = (float) config('search.verify.drift_alert_percent', 1.0);
            if ($driftPercent > $alertThreshold) {
                try {
                    app(AlertNotifier::class)->send(
                        'warning',
                        'Search Drift Detected',
                        "Search index drift ({$driftPercent}%) exceeds threshold ({$alertThreshold}%). Missing: " . count($missingIds) . ", Extra: " . count($extraIds)
                    );
                } catch (Throwable) {
                    // Non-blocking alert failure
                }
            }

            $meta = [
                'db_count' => $dbCount,
                'meili_count' => $meiliCount,
                'missing_count' => count($missingIds),
                'extra_count' => count($extraIds),
                'drift_percent' => $driftPercent,
                'repaired' => $repair,
            ];

            $run->update([
                'status' => 'succeeded',
                'docs_total' => $dbCount,
                'docs_indexed' => $meiliCount,
                'finished_at' => now(),
                'meta' => $meta,
            ]);

            $this->info("Verification complete: DB={$dbCount}, Meili={$meiliCount}, Drift={$driftPercent}% (Missing=" . count($missingIds) . ", Extra=" . count($extraIds) . ")");

            if ($driftPercent > $alertThreshold && ! $repair) {
                return self::FAILURE;
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $errorMsg = $client->redact($e->getMessage());

            $run->update([
                'status' => 'failed',
                'error' => $errorMsg,
                'finished_at' => now(),
            ]);

            $this->error("Verification failed: {$errorMsg}");
            return self::FAILURE;
        }
    }
}
