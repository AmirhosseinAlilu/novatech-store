<?php

namespace App\Services\Search;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SearchCircuitBreaker
{
    private const FAILURES_KEY = 'search_circuit_breaker_failures';

    private const OPEN_UNTIL_KEY = 'search_circuit_breaker_open_until';

    /**
     * Check if the circuit breaker is currently open (blocking Meilisearch calls).
     */
    public function isOpen(): bool
    {
        return Cache::has(self::OPEN_UNTIL_KEY);
    }

    /**
     * Record a successful request to Meilisearch. Clears the consecutive failure count.
     */
    public function recordSuccess(): void
    {
        if (Cache::has(self::FAILURES_KEY)) {
            Cache::forget(self::FAILURES_KEY);
        }
    }

    /**
     * Record a failure from Meilisearch. If consecutive failures hit the threshold,
     * trips the circuit into an OPEN state for the cooldown duration.
     */
    public function recordFailure(Throwable $e): void
    {
        $threshold = (int) config('search.circuit_breaker.threshold', config('search.meili.circuit.failure_threshold', 5));
        $windowSeconds = (int) config('search.circuit_breaker.window_seconds', config('search.meili.circuit.failure_window', 30));
        $cooldownSeconds = (int) config('search.circuit_breaker.cooldown_seconds', config('search.meili.circuit.reset_timeout', 30));

        $failures = (int) Cache::get(self::FAILURES_KEY, 0) + 1;
        Cache::put(self::FAILURES_KEY, $failures, $windowSeconds);

        Log::warning('Meilisearch call failed', [
            'failures' => $failures,
            'threshold' => $threshold,
            'error' => $e->getMessage(),
        ]);

        if ($failures >= $threshold) {
            Cache::put(self::OPEN_UNTIL_KEY, now()->addSeconds($cooldownSeconds)->toIso8601String(), $cooldownSeconds);
            Cache::forget(self::FAILURES_KEY);

            Log::error("Search circuit breaker OPENED for {$cooldownSeconds}s after {$failures} consecutive failures");
        }
    }

    /**
     * Manually reset the circuit breaker to closed state.
     */
    public function reset(): void
    {
        Cache::forget(self::FAILURES_KEY);
        Cache::forget(self::OPEN_UNTIL_KEY);
    }
}
