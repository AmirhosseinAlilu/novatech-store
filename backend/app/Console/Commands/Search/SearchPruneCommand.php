<?php

namespace App\Console\Commands\Search;

use App\Models\Search\SearchIndexOutbox;
use App\Models\Search\SearchRun;
use App\Models\Search\SearchTermDaily;
use Illuminate\Console\Command;

final class SearchPruneCommand extends Command
{
    protected $signature = 'search:prune';
    protected $description = 'Prune old search outbox parked rows, search runs, and daily analytics';

    public function handle(): int
    {
        // 1. Delete parked outbox items older than 14 days
        $prunedOutbox = SearchIndexOutbox::query()
            ->where('attempts', '>=', 8)
            ->where('updated_at', '<', now()->subDays(14))
            ->delete();

        // 2. Delete search runs older than 180 days
        $prunedRuns = SearchRun::query()
            ->where('created_at', '<', now()->subDays(180))
            ->delete();

        // 3. Delete search term daily analytics past retention
        $retentionDays = (int) config('search.analytics.retention_days', 400);
        $prunedDaily = SearchTermDaily::query()
            ->where('date', '<', now()->subDays($retentionDays)->toDateString())
            ->delete();

        $this->info("Pruned: {$prunedOutbox} parked outbox rows, {$prunedRuns} search runs, {$prunedDaily} analytics rows.");

        return self::SUCCESS;
    }
}
