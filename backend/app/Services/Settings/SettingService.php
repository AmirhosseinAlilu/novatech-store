<?php

namespace App\Services\Settings;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

final class SettingService
{
    private const CACHE_PREFIX = 'system_setting:';

    public const ALLOWED_SETTINGS = [
        'integrations.enabled' => 'boolean',
        'messaging.sms.enabled' => 'boolean',
        'messaging.sms.daily_cap' => 'integer',
        'returns.enabled' => 'boolean',
        'returns.window_days' => 'integer',
        'returns.policy_text' => 'string',
        'search.meilisearch_enabled' => 'boolean',
        'seo.default_title_suffix' => 'string',
        'seo.default_description' => 'string',
        'seo.default_og_image' => 'string',
        'seo.organization_logo' => 'string',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        if (! array_key_exists($key, self::ALLOWED_SETTINGS)) {
            throw new InvalidArgumentException("Setting '{$key}' is not in the system allowlist.");
        }

        return Cache::rememberForever(self::CACHE_PREFIX . $key, function () use ($key, $default) {
            $record = Setting::find($key);
            if ($record !== null) {
                return $record->value;
            }

            // Fallback for integrations.enabled to config
            if ($key === 'integrations.enabled') {
                return (bool) config('integrations.enabled', false);
            }

            // Fallback for messaging.sms.enabled to config
            if ($key === 'messaging.sms.enabled') {
                return (bool) config('messaging.sms.enabled', true);
            }

            // Fallback for messaging.sms.daily_cap to config
            if ($key === 'messaging.sms.daily_cap') {
                return (int) config('messaging.sms.daily_cap', 5000);
            }

            // Fallbacks for returns
            if ($key === 'returns.enabled') {
                return (bool) config('returns.enabled', true);
            }
            if ($key === 'returns.window_days') {
                return (int) config('returns.window_days', 7);
            }
            if ($key === 'returns.policy_text') {
                return (string) config('returns.policy_text', '');
            }

            // Fallback for search.meilisearch_enabled to config
            if ($key === 'search.meilisearch_enabled') {
                return (bool) config('search.meilisearch_enabled', true);
            }

            return $default;
        });
    }

    public static function set(string $key, mixed $value): void
    {
        if (! array_key_exists($key, self::ALLOWED_SETTINGS)) {
            throw new InvalidArgumentException("Setting '{$key}' is not in the system allowlist.");
        }

        $expectedType = self::ALLOWED_SETTINGS[$key];
        if ($expectedType === 'boolean') {
            $value = (bool) $value;
        } elseif ($expectedType === 'string' && $value !== null) {
            $value = (string) $value;
        }

        Setting::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );

        Cache::forget(self::CACHE_PREFIX . $key);
    }

    public static function isIntegrationsEnabled(): bool
    {
        return (bool) self::get('integrations.enabled', false);
    }
}
