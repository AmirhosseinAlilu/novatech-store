<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * The catalog cache versioning scheme.
 *
 * The brief bans cache tags (no Redis) and wants cheap invalidation: a version
 * counter per namespace that is folded into every key. Bumping the counter
 * orphans every key minted under the old version — the entries themselves
 * expire on their own TTL and the new version's keys miss on first read, which
 * is the whole mechanism. No flush(), no guessing which keys a write touched.
 *
 * Two namespaces exist so far:
 *
 *   catalog    listings, facets, suggestions, the category tree — anything a
 *              customer-facing endpoint cached. Bumped by every catalog write:
 *              product/variant/image/attribute/brand/category changes.
 *   search     popular terms and suggestions — bumped by the same writes plus
 *              the search-logging job, which is what keeps /search/popular from
 *              going stale.
 *
 * Usage:
 *
 *   CacheVersion::remember('products:list:'.$hash, fn () => …);   // catalog
 *   CacheVersion::bump('catalog');                                // invalidate
 */
final class CacheVersion
{
    /** @var array<string, int> */
    private static array $runtimeVersions = [];

    /** @var array<string, mixed> */
    private static array $memo = [];

    /**
     * Per-namespace TTLs in seconds. Values are how long a stale page is
     * acceptable for, not a correctness boundary — correctness is the version
     * counter's job.
     *
     * @var array<string, int>
     */
    private const TTL = [
        'catalog' => 3600,
        'search' => 3600,
        'content' => 3600,
    ];

    /**
     * Reset request-scoped runtime cache. Useful for test teardowns.
     */
    public static function flushRuntime(): void
    {
        self::$runtimeVersions = [];
        self::$memo = [];
    }

    /**
     * The current version of a namespace. Missing is v1 — the counter starts
     * counting from the first bump.
     */
    public static function current(string $namespace): int
    {
        if (isset(self::$runtimeVersions[$namespace])) {
            return self::$runtimeVersions[$namespace];
        }

        $version = (int) Cache::get(self::key($namespace), 1);
        self::$runtimeVersions[$namespace] = $version;

        return $version;
    }

    /**
     * Invalidate every key minted under the current version.
     */
    public static function bump(string $namespace): void
    {
        unset(self::$runtimeVersions[$namespace]);
        self::$memo = [];
        Cache::increment(self::key($namespace));
    }

    /**
     * Read-through cache keyed under the current version.
     *
     * In-process memoization avoids duplicate cache hits within the same lifecycle,
     * while storing to Laravel cache for cross-request sharing.
     */
    public static function remember(string $namespace, string $key, Closure $compute, ?int $ttl = null): mixed
    {
        $versioned = sprintf('%s:v%d:%s', $namespace, self::current($namespace), $key);

        if (array_key_exists($versioned, self::$memo)) {
            return self::$memo[$versioned];
        }

        $cached = Cache::get($versioned);
        if ($cached !== null) {
            self::$memo[$versioned] = $cached;

            return $cached;
        }

        $result = $compute();
        Cache::put($versioned, $result, $ttl ?? self::TTL[$namespace] ?? 60);
        self::$memo[$versioned] = $result;

        return $result;
    }

    /**
     * Forget one key under the current version. Rarely needed — bump() covers
     * everything — but a caller that knows exactly which key changed can pay a
     * smaller invalidation.
     */
    public static function forget(string $namespace, string $key): void
    {
        $versioned = sprintf('%s:v%d:%s', $namespace, self::current($namespace), $key);
        unset(self::$memo[$versioned]);
        Cache::forget($versioned);
    }

    private static function key(string $namespace): string
    {
        return "cache-version:{$namespace}";
    }
}
