<?php

namespace App\Services\Integrations;

use App\Models\Integrations\ApiClient;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;

final class OrderLookupThrottler
{
    private const MAX_FAILURES = 5;
    private const WINDOW_SECONDS = 900; // 15 minutes
    private const TARGET_DURATION_US = 200_000; // 200ms target equalized duration

    /**
     * Check if client is locked out from order lookup due to repeated failures.
     */
    public static function checkLockout(ApiClient $client): void
    {
        $key = self::failureKey($client);
        $failures = (int) Cache::get($key, 0);

        if ($failures >= self::MAX_FAILURES) {
            $response = \App\Support\ApiResponse::error(
                'ORDER_LOOKUP_LOCKED',
                'Too many failed order lookup attempts. Please try again in 15 minutes.',
                429
            )->header('Retry-After', (string) self::WINDOW_SECONDS);

            throw new HttpResponseException($response);
        }
    }

    /**
     * Record a failed lookup attempt.
     */
    public static function recordFailure(ApiClient $client): void
    {
        $key = self::failureKey($client);
        $failures = (int) Cache::get($key, 0) + 1;

        Cache::put($key, $failures, now()->addSeconds(self::WINDOW_SECONDS));
    }

    /**
     * Reset failure counter after a successful lookup.
     */
    public static function recordSuccess(ApiClient $client): void
    {
        Cache::forget(self::failureKey($client));
    }

    /**
     * Equalize timing to target duration (~200ms) to defeat timing attacks.
     */
    public static function equalizeTiming(float $startTime): void
    {
        $elapsedUs = (int) ((microtime(true) - $startTime) * 1_000_000);
        $remainingUs = self::TARGET_DURATION_US - $elapsedUs;

        if ($remainingUs > 0 && $remainingUs <= self::TARGET_DURATION_US) {
            usleep($remainingUs);
        }
    }

    private static function failureKey(ApiClient $client): string
    {
        return "integrations:order_lookup_failures:{$client->id}";
    }
}
