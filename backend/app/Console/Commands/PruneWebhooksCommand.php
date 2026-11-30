<?php

namespace App\Console\Commands;

use App\Models\Integrations\WebhookDelivery;
use Illuminate\Console\Command;

final class PruneWebhooksCommand extends Command
{
    protected $signature = 'webhooks:prune {--days=30 : Prune deliveries older than specified days}';
    protected $description = 'Prune old delivered or failed webhook delivery records';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $cutoff = now()->subDays($days);

        $deleted = WebhookDelivery::query()
            ->whereIn('status', ['delivered', 'failed', 'suppressed'])
            ->where('created_at', '<', $cutoff)
            ->delete();

        $this->info("Pruned {$deleted} historical webhook delivery record(s) older than {$days} days.");
        return self::SUCCESS;
    }
}
