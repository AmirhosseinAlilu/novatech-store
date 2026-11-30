<?php

namespace App\Console\Commands\Search;

use App\Models\Search\SearchIndexOutbox;
use App\Models\Search\SearchRun;
use App\Services\Search\MeiliClient;
use App\Services\Search\SearchIndexNames;
use App\Services\Settings\SettingService;
use Illuminate\Console\Command;
use Throwable;

final class SearchStatusCommand extends Command
{
    protected $signature = 'search:status {--json : Output as JSON}';
    protected $description = 'Display search engine health, index statistics, and outbox lag';

    public function handle(MeiliClient $client): int
    {
        $engine = (string) config('search.engine', 'database');
        $enabled = (bool) SettingService::get('search.meilisearch_enabled', true);

        $healthStatus = 'unknown';
        $version = 'unknown';
        $productsDocs = 0;
        $categoriesDocs = 0;
        $brandsDocs = 0;

        try {
            $health = $client->health();
            $healthStatus = $health['status'] ?? 'available';

            // Stats
            $prodStats = $client->stats(SearchIndexNames::products());
            $productsDocs = $prodStats['numberOfDocuments'] ?? 0;
        } catch (Throwable) {
            $healthStatus = 'unavailable';
        }

        // Outbox stats
        $outboxTotal = SearchIndexOutbox::query()->count();
        $oldestRow = SearchIndexOutbox::query()->orderBy('created_at')->first();
        $oldestAgeMinutes = $oldestRow ? (int) $oldestRow->created_at->diffInMinutes(now()) : 0;
        $parkedCount = SearchIndexOutbox::query()->where('attempts', '>=', 8)->count();

        // Runs
        $lastReindex = SearchRun::query()->where('type', 'reindex')->latest()->first();
        $lastVerify = SearchRun::query()->where('type', 'verify')->latest()->first();

        $data = [
            'engine' => $engine,
            'meilisearch_enabled' => $enabled,
            'health' => $healthStatus,
            'indexes' => [
                'products' => [
                    'name' => SearchIndexNames::products(),
                    'documents' => $productsDocs,
                ],
            ],
            'outbox' => [
                'total' => $outboxTotal,
                'oldest_age_minutes' => $oldestAgeMinutes,
                'parked' => $parkedCount,
            ],
            'last_reindex' => $lastReindex ? [
                'status' => $lastReindex->status,
                'docs_total' => $lastReindex->docs_total,
                'finished_at' => $lastReindex->finished_at?->toIso8601String(),
            ] : null,
            'last_verify' => $lastVerify ? [
                'status' => $lastVerify->status,
                'meta' => $lastVerify->meta,
                'finished_at' => $lastVerify->finished_at?->toIso8601String(),
            ] : null,
        ];

        if ($this->option('json')) {
            $this->line(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return self::SUCCESS;
        }

        $this->info("Search Engine: {$engine} (Meilisearch Enabled: " . ($enabled ? 'Yes' : 'No') . ")");
        $this->info("Meilisearch Health: {$healthStatus}");
        $this->table(['Metric', 'Value'], [
            ['Products Indexed', $productsDocs],
            ['Outbox Queued', $outboxTotal],
            ['Outbox Oldest Age', "{$oldestAgeMinutes} min"],
            ['Outbox Parked', $parkedCount],
            ['Last Reindex', $lastReindex ? "{$lastReindex->status} ({$lastReindex->finished_at})" : 'Never'],
            ['Last Verify', $lastVerify ? "{$lastVerify->status} ({$lastVerify->finished_at})" : 'Never'],
        ]);

        return self::SUCCESS;
    }
}
