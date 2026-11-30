<?php

namespace App\Console\Commands;

use App\Jobs\DeliverWebhookJob;
use App\Models\Integrations\WebhookDelivery;
use App\Services\Settings\SettingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class DispatchDueWebhooksCommand extends Command
{
    protected $signature = 'webhooks:dispatch-due {--batch=50 : Maximum number of deliveries to claim}';
    protected $description = 'Lease and dispatch pending and retrying webhook deliveries';

    public function handle(): int
    {
        if (! SettingService::isIntegrationsEnabled()) {
            $this->info('Integrations are disabled; skipping webhook dispatch.');
            return self::SUCCESS;
        }

        $batchSize = (int) $this->option('batch');

        // 1. Find candidate delivery IDs due for execution
        $candidateIds = WebhookDelivery::query()
            ->whereIn('status', ['pending', 'retrying'])
            ->where(function ($q) {
                $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('locked_until')->orWhere('locked_until', '<', now());
            })
            ->limit($batchSize)
            ->pluck('id')
            ->all();

        if (empty($candidateIds)) {
            return self::SUCCESS;
        }

        // 2. Atomic lease claim for 2 minutes to prevent double-dispatch under concurrency
        $leaseExpiry = now()->addMinutes(2);

        $affected = DB::table('webhook_deliveries')
            ->whereIn('id', $candidateIds)
            ->where(function ($q) {
                $q->whereNull('locked_until')->orWhere('locked_until', '<', now());
            })
            ->update(['locked_until' => $leaseExpiry]);

        if ($affected === 0) {
            return self::SUCCESS;
        }

        // 3. Select the rows successfully locked by this worker
        $claimedDeliveries = WebhookDelivery::query()
            ->whereIn('id', $candidateIds)
            ->where('locked_until', $leaseExpiry)
            ->get();

        foreach ($claimedDeliveries as $delivery) {
            DeliverWebhookJob::dispatch($delivery->id);
        }

        $this->info("Claimed and dispatched {$claimedDeliveries->count()} webhook delivery job(s).");
        return self::SUCCESS;
    }
}
