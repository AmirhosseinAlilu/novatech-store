<?php

namespace App\Services\Integrations;

use App\Models\Integrations\ApiClient;
use App\Models\Integrations\ApiClientAudit;
use App\Services\Alerts\AlertNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class ApiClientService
{
    private const BASE62_ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public static function generateSecret(): string
    {
        $secret = '';
        for ($i = 0; $i < 43; $i++) {
            $secret .= self::BASE62_ALPHABET[random_int(0, 61)];
        }
        return $secret;
    }

    public static function generateKeyId(): string
    {
        return Str::lower(Str::random(16));
    }

    public static function resolveEnv(): string
    {
        $env = app()->environment();
        return match ($env) {
            'production' => 'prod',
            'testing' => 'test',
            default => 'dev',
        };
    }

    public static function formatKey(string $env, string $keyId, string $secret): string
    {
        return "shk_{$env}_{$keyId}_{$secret}";
    }

    /**
     * @return array{prefix: string, env: string, key_id: string, secret: string}|null
     */
    public static function parseKey(string $token): ?array
    {
        $parts = explode('_', trim($token));
        if (count($parts) !== 4 || $parts[0] !== 'shk') {
            return null;
        }

        return [
            'prefix' => $parts[0],
            'env' => $parts[1],
            'key_id' => $parts[2],
            'secret' => $parts[3],
        ];
    }

    /**
     * @param array{name: string, scopes: list<string>, ip_allowlist?: list<string>|null, expires_at?: string|null} $data
     * @return array{client: ApiClient, key: string}
     */
    public static function createClient(array $data, ?int $userId = null): array
    {
        $env = self::resolveEnv();
        $keyId = self::generateKeyId();
        $secret = self::generateSecret();
        $secretHash = hash('sha256', $secret);

        $client = ApiClient::create([
            'name' => $data['name'],
            'key_id' => $keyId,
            'secret_hash' => $secretHash,
            'scopes' => array_values(array_unique($data['scopes'] ?? [])),
            'ip_allowlist' => ! empty($data['ip_allowlist']) ? array_values(array_unique($data['ip_allowlist'])) : null,
            'expires_at' => $data['expires_at'] ?? null,
            'is_active' => true,
            'created_by' => $userId,
        ]);

        $fullKey = self::formatKey($env, $keyId, $secret);

        return [
            'client' => $client,
            'key' => $fullKey,
        ];
    }

    /**
     * @return array{client: ApiClient, key: string}
     */
    public static function rotateClientSecret(ApiClient $client, bool $grace = false): array
    {
        $env = self::resolveEnv();
        $newSecret = self::generateSecret();
        $newSecretHash = hash('sha256', $newSecret);

        if ($grace) {
            $client->previous_secret_hash = $client->secret_hash;
            $client->previous_secret_expires_at = now()->addHours(24);
        } else {
            $client->previous_secret_hash = null;
            $client->previous_secret_expires_at = null;
        }

        $client->secret_hash = $newSecretHash;
        $client->failed_attempts = 0;
        $client->locked_until = null;
        $client->save();

        $fullKey = self::formatKey($env, $client->key_id, $newSecret);

        return [
            'client' => $client,
            'key' => $fullKey,
        ];
    }

    /**
     * Authenticate an inbound API client request with timing equalization.
     *
     * @return array{client: ?ApiClient, status: string}
     */
    public static function authenticate(Request $request): array
    {
        $bearerToken = (string) $request->bearerToken();
        $parsed = self::parseKey($bearerToken);

        $dummyHash = hash('sha256', 'dummy_hash_for_timing_equalization');

        if ($parsed === null) {
            hash_equals($dummyHash, hash('sha256', 'invalid_secret_token'));
            return ['client' => null, 'status' => 'invalid_key_format'];
        }

        $keyId = $parsed['key_id'];
        $secret = $parsed['secret'];
        $providedHash = hash('sha256', $secret);

        $client = ApiClient::where('key_id', $keyId)->first();

        if (! $client) {
            hash_equals($dummyHash, $providedHash);
            return ['client' => null, 'status' => 'client_not_found'];
        }

        // Verify secret hash (active or valid previous under grace window)
        $isPrimaryMatch = hash_equals($client->secret_hash, $providedHash);
        $isGraceMatch = false;

        if (! $isPrimaryMatch && $client->previous_secret_hash !== null && $client->previous_secret_expires_at !== null) {
            if ($client->previous_secret_expires_at->isFuture()) {
                $isGraceMatch = hash_equals($client->previous_secret_hash, $providedHash);
            }
        }

        if (! $isPrimaryMatch && ! $isGraceMatch) {
            self::recordAuthFailure($client);
            return ['client' => null, 'status' => 'invalid_secret'];
        }

        // Check if locked
        if ($client->isLocked()) {
            return ['client' => null, 'status' => 'client_locked'];
        }

        // Check if active
        if (! $client->is_active) {
            return ['client' => null, 'status' => 'client_inactive'];
        }

        // Check if expired
        if ($client->isExpired()) {
            return ['client' => null, 'status' => 'client_expired'];
        }

        // Reset failed attempts on valid authentication
        if ($client->failed_attempts > 0) {
            $client->failed_attempts = 0;
            $client->save();
        }

        return ['client' => $client, 'status' => 'ok'];
    }

    public static function recordAuthFailure(ApiClient $client): void
    {
        $cacheKey = "api_client_failures:{$client->id}";
        $failures = (int) Cache::get($cacheKey, 0) + 1;
        Cache::put($cacheKey, $failures, now()->addMinute());

        $client->increment('failed_attempts');

        if ($failures >= 10 || $client->failed_attempts >= 10) {
            $client->update(['locked_until' => now()->addMinutes(15)]);

            try {
                $alertNotifier = app(AlertNotifier::class);
                $alertNotifier->send(
                    'warning',
                    'API Client Locked',
                    "API Client '{$client->name}' ({$client->key_id}) has been locked for 15 minutes due to 10 authentication failures within 1 minute.",
                    ['client_id' => $client->id, 'key_id' => $client->key_id]
                );
            } catch (\Throwable $e) {
                // Non-blocking alert failure
            }
        }
    }

    public static function recordAudit(ApiClient $client, Request $request, int $status): void
    {
        $appKey = (string) config('app.key');
        $ip = $request->ip() ?? '127.0.0.1';
        $ipHash = hash_hmac('sha256', $ip, $appKey);
        $requestId = $request->header('X-Request-Id') ?? (string) Str::uuid();

        ApiClientAudit::create([
            'client_id' => $client->id,
            'route' => $request->path(),
            'method' => substr($request->method(), 0, 10),
            'status' => $status,
            'ip_hash' => $ipHash,
            'request_id' => substr($requestId, 0, 64),
            'created_at' => now(),
        ]);
    }

    public static function touchLastUsed(ApiClient $client, Request $request): void
    {
        // Throttle database update to at most once per minute
        if ($client->last_used_at === null || $client->last_used_at->diffInSeconds(now()) >= 60) {
            $appKey = (string) config('app.key');
            $ip = $request->ip() ?? '127.0.0.1';
            $ipHash = hash_hmac('sha256', $ip, $appKey);

            $client->last_used_at = now();
            $client->last_used_ip_hash = $ipHash;
            $client->save();
        }
    }
}
