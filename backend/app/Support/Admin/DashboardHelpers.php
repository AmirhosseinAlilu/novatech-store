<?php

declare(strict_types=1);

namespace App\Support\Admin;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Dashboard-specific helpers shared between all metric endpoints.
 *
 * Date-range parsing: validates the `range` param (7d/30d/90d/custom) and
 * returns a [from, to] Carbon pair. Throws HttpResponseException on bad
 * input so the controller can turn it into a 422.
 *
 * Display timezone: date groupings for sales buckets use the configured
 * `app.display_timezone` (defaulting to `'UTC'`) in Carbon operations so
 * timestamps land on the expected calendar day.
 *
 * Delta computation: the previous equal-length period is computed by
 * subtracting the period length from `from` — no overlap or lookahead.
 */
final class DashboardHelpers
{
    public const CACHE_TTL_SECONDS = 60;

    public const VALID_RANGES = ['7d', '30d', '90d', 'custom'];

    public const MAX_RANGE_DAYS = 366;

    /** Default display timezone fallback. */
    public const TZ = 'UTC';

    public static function timezone(): string
    {
        return (string) config('app.display_timezone', 'UTC');
    }

    /**
     * @throws \Symfony\Component\HttpKernel\Exception\HttpResponseException
     */
    public static function parseRange(string $range, ?Carbon $from, ?Carbon $to): array
    {
        $tz = self::timezone();

        return match ($range) {
            '7d' => [Carbon::now($tz)->subDays(6)->startOfDay(), Carbon::now($tz)->endOfDay()],
            '30d' => [Carbon::now($tz)->subDays(29)->startOfDay(), Carbon::now($tz)->endOfDay()],
            '90d' => [Carbon::now($tz)->subDays(89)->startOfDay(), Carbon::now($tz)->endOfDay()],
            'custom' => self::parseCustomRange($from, $to),
            default => throw new \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException(
                "Invalid range. Must be one of: 7d, 30d, 90d, custom."
            ),
        };
    }

    /**
     * @throws \Symfony\Component\HttpKernel\Exception\HttpResponseException
     */
    private static function parseCustomRange(?Carbon $from, ?Carbon $to): array
    {
        if (! $from || ! $to) {
            throw new \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException(
                'Custom range requires both `from` and `to` as ISO 8601 dates.'
            );
        }

        if ($from->greaterThan($to)) {
            throw new \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException(
                '`from` must not be after `to`.'
            );
        }

        $days = $from->diffInDays($to) + 1; // inclusive
        if ($days > self::MAX_RANGE_DAYS) {
            throw new \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException(
                "Custom range may not exceed 366 days (got {$days})."
            );
        }

        return [$from->startOfDay(), $to->endOfDay()];
    }

    /**
     * The immediately preceding period of the same length, for delta math.
     *
     * @return array{Carbon, Carbon}
     */
    public static function previousPeriod(Carbon $from, Carbon $to): array
    {
        $length = $from->diffInDays($to) + 1;

        return [
            $from->copy()->subDays($length)->startOfDay(),
            $from->copy()->subDay()->endOfDay(),
        ];
    }

    /**
     * Cache key unique per endpoint + user + date params.
     */
    public static function cacheKey(string $endpoint, int $userId, Carbon $from, Carbon $to): string
    {
        return "admin:{$endpoint}:user:{$userId}:from:{$from->toDateString()}:to:{$to->toDateString()}";
    }

    /**
     * Calendar-day buckets as keys — zero-filled across the whole period.
     *
     * Returns a map of "Y-m-d" => 0 for every calendar day in [from, to].
     * Revenue/sales data is merged in on top of these defaults so every
     * bucket is present in the response (no gaps in chart data).
     *
     * @return Collection<string, int|float>
     */
    public static function zeroFilledDays(Carbon $from, Carbon $to): Collection
    {
        $tz = self::timezone();
        $days = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            // Normalise to configured display timezone day boundary
            $displayDay = $day->setTimezone($tz)->toDateString();
            $days[$displayDay] = 0;
        }
        return collect($days);
    }
}
