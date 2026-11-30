<?php

namespace App\Console\Commands;

use App\Services\Alerts\AlertNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class OpsCheckCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ops:check
                            {--notify : Dispatch alerts via AlertNotifier if any check fails}
                            {--json : Output health check results as JSON}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Perform comprehensive operations, database, queue, and backup health checks';

    public function handle(AlertNotifier $notifier): int
    {
        $checks = [];
        $overallHealthy = true;

        // 1. Database Check
        $dbStart = microtime(true);
        try {
            DB::connection()->getPdo();
            DB::select('SELECT 1');
            $dbDuration = round((microtime(true) - $dbStart) * 1000, 2);
            $checks['database'] = [
                'status' => 'ok',
                'latency_ms' => $dbDuration,
                'message' => 'Connection established and read query verified.',
            ];
        } catch (Throwable $e) {
            $overallHealthy = false;
            $checks['database'] = [
                'status' => 'fail',
                'latency_ms' => null,
                'message' => 'Database connection failed: ' . $e->getMessage(),
            ];
        }

        // 2. Cache Check
        $cacheStart = microtime(true);
        try {
            $probeKey = 'ops_probe_' . uniqid();
            Cache::put($probeKey, 'ok', 10);
            $probeVal = Cache::get($probeKey);
            Cache::forget($probeKey);

            $cacheDuration = round((microtime(true) - $cacheStart) * 1000, 2);
            if ($probeVal === 'ok') {
                $checks['cache'] = [
                    'status' => 'ok',
                    'latency_ms' => $cacheDuration,
                    'message' => 'Write, read, and delete verified.',
                ];
            } else {
                $overallHealthy = false;
                $checks['cache'] = [
                    'status' => 'fail',
                    'latency_ms' => $cacheDuration,
                    'message' => 'Cache read returned unexpected value.',
                ];
            }
        } catch (Throwable $e) {
            $overallHealthy = false;
            $checks['cache'] = [
                'status' => 'fail',
                'latency_ms' => null,
                'message' => 'Cache failure: ' . $e->getMessage(),
            ];
        }

        // 3. Disk Space Check
        try {
            $storagePath = storage_path();
            $freeBytes = @disk_free_space($storagePath);
            $totalBytes = @disk_total_space($storagePath);

            if ($freeBytes !== false && $totalBytes !== false && $totalBytes > 0) {
                $freeGb = round($freeBytes / 1024 / 1024 / 1024, 2);
                $totalGb = round($totalBytes / 1024 / 1024 / 1024, 2);
                $freePercent = round(($freeBytes / $totalBytes) * 100, 1);

                $isDiskLow = $freeGb < 1.0 || $freePercent < 10.0;
                if ($isDiskLow) {
                    $overallHealthy = false;
                }

                $checks['disk_space'] = [
                    'status' => $isDiskLow ? 'warning' : 'ok',
                    'free_gb' => $freeGb,
                    'total_gb' => $totalGb,
                    'free_percent' => $freePercent,
                    'message' => "{$freeGb} GB free of {$totalGb} GB ({$freePercent}% available).",
                ];
            } else {
                $checks['disk_space'] = [
                    'status' => 'ok',
                    'message' => 'Disk metrics unavailable on current filesystem.',
                ];
            }
        } catch (Throwable $e) {
            $checks['disk_space'] = [
                'status' => 'warning',
                'message' => 'Could not determine disk metrics: ' . $e->getMessage(),
            ];
        }

        // 4. Queue Backlog Check
        try {
            $pendingJobs = 0;
            $failedRecentJobs = 0;

            if (Schema::hasTable('jobs')) {
                $pendingJobs = DB::table('jobs')->count();
            }

            if (Schema::hasTable('failed_jobs')) {
                $failedRecentJobs = DB::table('failed_jobs')
                    ->where('failed_at', '>=', now()->subHours(24))
                    ->count();
            }

            $isQueueOverloaded = $pendingJobs > 500 || $failedRecentJobs > 20;
            if ($isQueueOverloaded) {
                $overallHealthy = false;
            }

            $checks['queue'] = [
                'status' => $isQueueOverloaded ? 'warning' : 'ok',
                'pending_jobs' => $pendingJobs,
                'failed_jobs_24h' => $failedRecentJobs,
                'message' => "{$pendingJobs} pending jobs, {$failedRecentJobs} failed jobs in past 24h.",
            ];
        } catch (Throwable $e) {
            $checks['queue'] = [
                'status' => 'warning',
                'message' => 'Queue inspection error: ' . $e->getMessage(),
            ];
        }

        // 5. Backup Verification Status Check
        $backupStatusFile = config('shop.backup.status_path', '/var/backups/shop/backup-status.json');
        if (! file_exists($backupStatusFile)) {
            // Also check relative to storage for local/test fallback
            $fallbackFile = storage_path('app/backup-status.json');
            if (file_exists($fallbackFile)) {
                $backupStatusFile = $fallbackFile;
            }
        }

        if (file_exists($backupStatusFile)) {
            try {
                $backupData = json_decode((string) file_get_contents($backupStatusFile), true, 512, JSON_THROW_ON_ERROR);
                $backupTime = isset($backupData['timestamp']) ? \Illuminate\Support\Carbon::parse($backupData['timestamp']) : null;
                $hoursOld = $backupTime ? $backupTime->diffInHours(now()) : 999;
                $verified = (bool) ($backupData['restore_verified'] ?? false);

                $backupStatus = 'ok';
                $reasons = [];

                if ($hoursOld > 26) {
                    $backupStatus = 'warning';
                    $reasons[] = "Backup is {$hoursOld} hours old (>26h threshold).";
                }
                if (! $verified) {
                    $backupStatus = 'warning';
                    $reasons[] = 'Latest backup integrity restore verification failed.';
                }

                if ($backupStatus !== 'ok') {
                    $overallHealthy = false;
                }

                $checks['backup'] = [
                    'status' => $backupStatus,
                    'latest_timestamp' => $backupData['timestamp'] ?? null,
                    'hours_old' => $hoursOld,
                    'restore_verified' => $verified,
                    'tables_count' => $backupData['tables_count'] ?? null,
                    'message' => empty($reasons) ? 'Latest backup is verified and fresh.' : implode(' ', $reasons),
                ];
            } catch (Throwable $e) {
                $checks['backup'] = [
                    'status' => 'warning',
                    'message' => 'Failed to parse backup-status.json: ' . $e->getMessage(),
                ];
            }
        } else {
            $checks['backup'] = [
                'status' => 'notice',
                'message' => 'No backup status file found (expected at ' . $backupStatusFile . ').',
            ];
        }

        // 6. Messaging & SMS Outbox Health Check
        try {
            $today = \Carbon\Carbon::today()->toDateString();
            $totalSent = (int) Cache::get("sms_count:total:{$today}", 0);
            $dailyCap = (int) config('messaging.sms.daily_cap', 5000);
            $capUsagePercent = $dailyCap > 0 ? round(($totalSent / $dailyCap) * 100, 1) : 0;

            $backlogCount = \App\Models\Messaging\SmsMessage::where('status', 'queued')
                ->where('created_at', '<', now()->subMinutes(10))
                ->count();

            $smsWarnings = [];
            $smsStatus = 'ok';

            if ($capUsagePercent >= 80.0) {
                $smsWarnings[] = "Daily SMS cap usage is high ({$capUsagePercent}% used: {$totalSent}/{$dailyCap}).";
                $smsStatus = 'warning';
            }

            if ($backlogCount > 0) {
                $smsWarnings[] = "{$backlogCount} queued SMS message(s) older than 10 minutes (outbox backlog).";
                $smsStatus = 'warning';
            }

            if ($smsStatus !== 'ok') {
                $overallHealthy = false;
            }

            $checks['messaging'] = [
                'status' => $smsStatus,
                'total_sent_today' => $totalSent,
                'daily_cap' => $dailyCap,
                'cap_usage_percent' => $capUsagePercent,
                'outbox_backlog' => $backlogCount,
                'message' => empty($smsWarnings)
                    ? "SMS outbox healthy ({$totalSent}/{$dailyCap} sent, 0 backlog)."
                    : implode(' ', $smsWarnings),
            ];
        } catch (Throwable $e) {
            $checks['messaging'] = [
                'status' => 'warning',
                'message' => 'Failed to check messaging status: ' . $e->getMessage(),
            ];
        }

        // 7. Returns & Refunds Health Check
        try {
            $stalePendingReturns = \App\Models\Returns\ReturnRequest::where('status', \App\Enums\ReturnStatus::RefundPending)
                ->where('created_at', '<', now()->subHours(72))
                ->count();

            $staleRefunds = \App\Models\Returns\Refund::whereIn('status', [
                \App\Enums\RefundStatus::Pending,
                \App\Enums\RefundStatus::ManualPending,
            ])
                ->where('created_at', '<', now()->subDays(7))
                ->count();

            $returnsStatus = 'ok';
            $returnsWarnings = [];

            if ($stalePendingReturns > 0) {
                $returnsWarnings[] = "{$stalePendingReturns} return request(s) stuck in refund_pending for >72h.";
                $returnsStatus = 'warning';
            }

            if ($staleRefunds > 0) {
                $returnsWarnings[] = "{$staleRefunds} refund(s) pending execution for >7 days.";
                $returnsStatus = 'warning';
            }

            if ($returnsStatus !== 'ok') {
                $overallHealthy = false;
            }

            $checks['returns'] = [
                'status' => $returnsStatus,
                'stale_pending_returns' => $stalePendingReturns,
                'stale_refunds' => $staleRefunds,
                'message' => empty($returnsWarnings)
                    ? 'Returns & refund ledger healthy (0 stale refunds).'
                    : implode(' ', $returnsWarnings),
            ];
        } catch (Throwable $e) {
            $checks['returns'] = [
                'status' => 'warning',
                'message' => 'Failed to check returns status: ' . $e->getMessage(),
            ];
        }

        // 10. Search Engine & Outbox Check (Phase 20)
        try {
            $searchEngine = config('search.engine', 'database');
            $searchEnabled = (bool) \App\Services\Settings\SettingService::get('search.meilisearch_enabled', true);

            if ($searchEngine === 'meilisearch' && $searchEnabled) {
                $searchStatus = 'ok';
                $searchWarnings = [];

                // A. Meilisearch Connectivity
                $meiliClient = app(\App\Services\Search\MeiliClient::class);
                try {
                    $health = $meiliClient->health();
                    if (($health['status'] ?? '') !== 'available') {
                        $searchStatus = 'warning';
                        $searchWarnings[] = 'Meilisearch reporting non-available health state.';
                    }
                } catch (Throwable) {
                    $searchStatus = 'warning';
                    $searchWarnings[] = 'Meilisearch instance unreachable.';
                }

                // B. Outbox Latency & Parked Rows
                if (Schema::hasTable('search_index_outbox')) {
                    $oldestRow = DB::table('search_index_outbox')->orderBy('created_at')->first();
                    $oldestAge = $oldestRow ? (int) \Carbon\Carbon::parse($oldestRow->created_at)->diffInMinutes(now()) : 0;
                    $parkedCount = DB::table('search_index_outbox')->where('attempts', '>=', 8)->count();

                    if ($oldestAge > 60) {
                        $searchStatus = 'fail';
                        $searchWarnings[] = "Outbox backlog critical: oldest item is {$oldestAge} min old.";
                    } elseif ($oldestAge > 10) {
                        if ($searchStatus !== 'fail') $searchStatus = 'warning';
                        $searchWarnings[] = "Outbox backlog warning: oldest item is {$oldestAge} min old.";
                    }

                    if ($parkedCount > 0) {
                        if ($searchStatus !== 'fail') $searchStatus = 'warning';
                        $searchWarnings[] = "Outbox contains {$parkedCount} parked row(s) requiring manual intervention.";
                    }
                }

                if ($searchStatus === 'fail') {
                    $overallHealthy = false;
                }

                $checks['search'] = [
                    'status' => $searchStatus,
                    'message' => empty($searchWarnings)
                        ? 'Meilisearch healthy and outbox running in real-time.'
                        : implode(' ', $searchWarnings),
                ];
            } else {
                $checks['search'] = [
                    'status' => 'ok',
                    'message' => "Search engine is '{$searchEngine}' (Meilisearch external checks skipped).",
                ];
            }
        } catch (Throwable $e) {
            $checks['search'] = [
                'status' => 'warning',
                'message' => 'Failed to check search engine status: ' . $e->getMessage(),
            ];
        }

        $payload = [
            'status' => $overallHealthy ? 'healthy' : 'unhealthy',
            'checked_at' => now()->toIso8601String(),
            'app_env' => app()->environment(),
            'checks' => $checks,
        ];

        if ($this->option('json')) {
            $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->outputSummaryTable($payload);
        }

        // Notify if requested and unhealthy
        if ($this->option('notify') && ! $overallHealthy) {
            $failures = [];
            foreach ($checks as $name => $data) {
                if (in_array($data['status'], ['fail', 'warning'], true)) {
                    $failures[] = "- {$name}: {$data['message']}";
                }
            }

            $notifier->send(
                level: 'critical',
                title: 'Ops Health Check Failure Detected',
                message: "One or more operational health checks failed:\n" . implode("\n", $failures),
                context: $payload
            );
        }

        return $overallHealthy ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function outputSummaryTable(array $payload): void
    {
        $statusLabel = $payload['status'] === 'healthy' ? '<info>HEALTHY</info>' : '<error>UNHEALTHY</error>';
        $this->line("\n=== Shop Infrastructure Ops Check: {$statusLabel} ({$payload['checked_at']}) ===");

        $rows = [];
        foreach ($payload['checks'] as $checkName => $details) {
            $statusBadge = match ($details['status']) {
                'ok' => '<info>OK</info>',
                'warning' => '<comment>WARN</comment>',
                'fail' => '<error>FAIL</error>',
                default => '<fg=gray>INFO</>',
            };

            $metric = isset($details['latency_ms']) ? "{$details['latency_ms']} ms" : '-';
            $rows[] = [$checkName, $statusBadge, $details['message'], $metric];
        }

        $this->table(['Component', 'Status', 'Message', 'Metric'], $rows);
    }
}
