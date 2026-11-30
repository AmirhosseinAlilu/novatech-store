<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class AdminHealthController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $status = 'healthy';
        $services = [];

        // 1. Database check
        try {
            $startDb = microtime(true);
            DB::connection()->getPdo();
            $dbLatencyMs = round((microtime(true) - $startDb) * 1000, 2);

            $services['database'] = [
                'status' => 'connected',
                'latency_ms' => $dbLatencyMs,
                'connection' => DB::getDefaultConnection(),
            ];
        } catch (Throwable $e) {
            $status = 'unhealthy';
            $services['database'] = [
                'status' => 'disconnected',
                'error' => config('app.debug') ? $e->getMessage() : 'Database connection error',
            ];
        }

        // 2. Cache check
        try {
            $cacheKey = 'health_ping_'.time();
            $startCache = microtime(true);
            Cache::put($cacheKey, 'ok', 10);
            $cacheVal = Cache::get($cacheKey);
            Cache::forget($cacheKey);
            $cacheLatencyMs = round((microtime(true) - $startCache) * 1000, 2);

            $services['cache'] = [
                'status' => $cacheVal === 'ok' ? 'operational' : 'degraded',
                'latency_ms' => $cacheLatencyMs,
                'store' => config('cache.default'),
            ];
        } catch (Throwable $e) {
            $status = 'unhealthy';
            $services['cache'] = [
                'status' => 'error',
                'error' => config('app.debug') ? $e->getMessage() : 'Cache service error',
            ];
        }

        // 3. Storage check
        try {
            $publicDisk = Storage::disk('public');
            $canWrite = $publicDisk->put('.health_test', 'ping');
            if ($canWrite) {
                $publicDisk->delete('.health_test');
            }

            $services['storage'] = [
                'status' => $canWrite ? 'writable' : 'read_only',
                'driver' => config('filesystems.disks.public.driver'),
            ];
        } catch (Throwable $e) {
            $services['storage'] = [
                'status' => 'error',
                'error' => config('app.debug') ? $e->getMessage() : 'Storage service error',
            ];
        }

        $system = [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'app_environment' => config('app.env'),
            'debug_mode' => (bool) config('app.debug'),
            'memory_usage_mb' => round(memory_get_usage(true) / 1024 / 1024, 2),
            'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
            'server_time' => now()->toIso8601String(),
        ];

        $releasePath = base_path('release.json');
        if (! file_exists($releasePath)) {
            $releasePath = base_path('../release.json');
        }
        $release = null;
        if (file_exists($releasePath)) {
            $releaseData = json_decode((string) file_get_contents($releasePath), true);
            if (is_array($releaseData)) {
                $release = [
                    'version' => $releaseData['version'] ?? 'unknown',
                    'git_sha' => $releaseData['git_sha'] ?? 'unknown',
                    'built_at' => $releaseData['built_at'] ?? null,
                ];
            }
        }

        $backupStatusFile = config('shop.backup.status_path', '/var/backups/shop/backup-status.json');
        if (! file_exists($backupStatusFile) && file_exists(storage_path('app/backup-status.json'))) {
            $backupStatusFile = storage_path('app/backup-status.json');
        }
        $backup = null;
        if (file_exists($backupStatusFile)) {
            $backupData = json_decode((string) file_get_contents($backupStatusFile), true);
            if (is_array($backupData)) {
                $backup = [
                    'timestamp' => $backupData['timestamp'] ?? null,
                    'restore_verified' => (bool) ($backupData['restore_verified'] ?? false),
                    'tables_count' => $backupData['tables_count'] ?? null,
                    'size_bytes' => $backupData['size_bytes'] ?? null,
                ];
            }
        }

        $payload = [
            'status' => $status,
            'release' => $release,
            'backup' => $backup,
            'services' => $services,
            'system' => $system,
        ];

        if ($status === 'unhealthy') {
            return ApiResponse::error(
                'SYSTEM_UNHEALTHY',
                'One or more critical system dependencies are unavailable.',
                JsonResponse::HTTP_SERVICE_UNAVAILABLE,
                null,
                $payload,
            );
        }

        return ApiResponse::success($payload);
    }
}
