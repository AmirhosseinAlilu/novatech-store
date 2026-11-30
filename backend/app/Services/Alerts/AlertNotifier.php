<?php

namespace App\Services\Alerts;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class AlertNotifier
{
    /**
     * Send an operational alert via the configured notification channel.
     *
     * @param  'info'|'warning'|'critical'|'emergency'  $level
     * @param  array<string, mixed>  $context
     */
    public function send(string $level, string $title, string $message, array $context = []): bool
    {
        $redactor = new \App\Logging\LogRedactor();
        $title = (string) $redactor->redact($title);
        $message = (string) $redactor->redact($message);
        $context = (array) $redactor->redact($context);

        $channel = (string) config('shop.alerts.channel', 'log');

        if ($channel === 'null') {
            return true;
        }

        // Throttle identical alerts to prevent alert storms
        $throttleMinutes = (int) config('shop.alerts.throttle_minutes', 15);
        if ($throttleMinutes > 0) {
            $cacheKey = 'alert_throttle_' . md5("{$level}:{$title}");
            if (Cache::has($cacheKey)) {
                Log::channel('shop')->info("Suppressed throttled alert: {$title}", [
                    'level' => $level,
                    'throttled_until' => Cache::get($cacheKey),
                ]);
                return false;
            }
            Cache::put($cacheKey, now()->addMinutes($throttleMinutes)->toIso8601String(), now()->addMinutes($throttleMinutes));
        }

        try {
            return match ($channel) {
                'webhook' => $this->sendWebhook($level, $title, $message, $context),
                'telegram' => $this->sendTelegram($level, $title, $message, $context),
                default => $this->sendLog($level, $title, $message, $context),
            };
        } catch (Throwable $e) {
            Log::channel('shop')->error('Failed to dispatch alert notification', [
                'channel' => $channel,
                'error' => $e->getMessage(),
                'title' => $title,
            ]);
            return false;
        }
    }

    private function sendLog(string $level, string $title, string $message, array $context): bool
    {
        $payload = array_merge($context, [
            'alert_title' => $title,
            'alert_message' => $message,
        ]);

        match ($level) {
            'warning' => Log::channel('shop')->warning("ALERT [{$level}]: {$title} - {$message}", $payload),
            'critical', 'emergency' => Log::channel('shop')->critical("ALERT [{$level}]: {$title} - {$message}", $payload),
            default => Log::channel('shop')->info("ALERT [{$level}]: {$title} - {$message}", $payload),
        };

        return true;
    }

    private function sendWebhook(string $level, string $title, string $message, array $context): bool
    {
        $url = (string) config('shop.alerts.webhook_url');
        if (empty($url)) {
            Log::channel('shop')->warning('Webhook alert configured but ALERT_WEBHOOK_URL is empty.');
            return false;
        }

        $payload = [
            'level' => strtoupper($level),
            'title' => $title,
            'message' => $message,
            'context' => $context,
            'app_env' => app()->environment(),
            'timestamp' => now()->toIso8601String(),
        ];

        $response = Http::timeout(5)
            ->connectTimeout(3)
            ->asJson()
            ->acceptJson()
            ->post($url, $payload);

        return $response->successful();
    }

    private function sendTelegram(string $level, string $title, string $message, array $context): bool
    {
        $botToken = (string) config('shop.alerts.telegram_bot_token');
        $chatId = (string) config('shop.alerts.telegram_chat_id');

        if (empty($botToken) || empty($chatId)) {
            Log::channel('shop')->warning('Telegram alert configured but token or chat ID is missing.');
            return false;
        }

        $emoji = match ($level) {
            'warning' => '⚠️',
            'critical' => '🚨',
            'emergency' => '🔥',
            default => 'ℹ️',
        };

        $textLines = [
            "{$emoji} *[Shop Alert - " . strtoupper($level) . "]*",
            "*Title:* " . $this->escapeMarkdown($title),
            "*Message:* " . $this->escapeMarkdown($message),
            "*Env:* `" . app()->environment() . "`",
            "*Time:* `" . now()->toIso8601String() . "`",
        ];

        if (! empty($context)) {
            $contextJson = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            if ($contextJson) {
                $textLines[] = "*Context:*```\n" . substr($contextJson, 0, 800) . "\n```";
            }
        }

        $url = "https://api.telegram.org/bot{$botToken}/sendMessage";

        $response = Http::timeout(5)
            ->connectTimeout(3)
            ->asJson()
            ->post($url, [
                'chat_id' => $chatId,
                'text' => implode("\n", $textLines),
                'parse_mode' => 'Markdown',
                'disable_web_page_preview' => true,
            ]);

        return $response->successful();
    }

    private function escapeMarkdown(string $text): string
    {
        return str_replace(['_', '*', '[', ']', '`'], ['\\_', '\\*', '\\[', '\\]', '\\`'], $text);
    }
}
