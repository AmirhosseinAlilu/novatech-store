<?php

namespace App\Jobs;

use App\Models\Integrations\WebhookDelivery;
use App\Models\Integrations\WebhookEndpoint;
use App\Services\Alerts\AlertNotifier;
use App\Services\Integrations\WebhookSigner;
use App\Services\Integrations\WebhookUrlGuard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Throwable;

final class DeliverWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $deliveryId)
    {
    }

    public function handle(): void
    {
        /** @var WebhookDelivery|null $delivery */
        $delivery = WebhookDelivery::with('endpoint')->find($this->deliveryId);
        if (! $delivery) {
            return;
        }

        /** @var WebhookEndpoint|null $endpoint */
        $endpoint = $delivery->endpoint;
        if (! $endpoint || ! $endpoint->is_active) {
            $delivery->update([
                'status' => 'suppressed',
                'locked_until' => null,
                'last_error' => 'Endpoint is inactive or removed.',
            ]);
            return;
        }

        // 1. SSRF validation & DNS pinning
        $guard = WebhookUrlGuard::validate($endpoint->url);
        if (! $guard['valid']) {
            $this->handleFailure($delivery, $endpoint, null, 0, "SSRF validation failed: {$guard['error']}");
            return;
        }

        // 2. Prepare payload & Stripe-style signature
        $rawBody = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $timestamp = time();

        $previousSecret = null;
        if ($endpoint->previous_secret !== null && $endpoint->previous_secret_expires_at !== null) {
            if ($endpoint->previous_secret_expires_at->isFuture()) {
                $previousSecret = $endpoint->previous_secret;
            }
        }

        $signatureHeader = WebhookSigner::sign($rawBody, $timestamp, $endpoint->secret, $previousSecret);

        $headers = [
            'Content-Type' => 'application/json',
            'User-Agent' => 'ShopWebhooks/1',
            'X-Shop-Event-Id' => $delivery->event_id,
            'X-Shop-Event-Type' => $delivery->event_type,
            'X-Shop-Timestamp' => (string) $timestamp,
            'X-Shop-Signature' => $signatureHeader,
        ];

        $host = $guard['host'];
        $port = $guard['port'];
        $ip = $guard['resolved_ip'];

        $startTime = microtime(true);
        $httpStatus = null;
        $error = null;

        try {
            // Pin connection to resolved IP via CURLOPT_RESOLVE to prevent DNS rebinding
            $response = Http::withHeaders($headers)
                ->timeout((int) config('integrations.webhooks.timeout', 5))
                ->connectTimeout(3)
                ->withOptions([
                    'allow_redirects' => false,
                    'curl' => [
                        CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"],
                        CURLOPT_FOLLOWLOCATION => false,
                        CURLOPT_BUFFERSIZE => 65536,
                    ],
                ])
                ->withBody($rawBody, 'application/json')
                ->post($endpoint->url);

            $durationMs = (int) round((microtime(true) - $startTime) * 1000);
            $httpStatus = $response->status();

            if ($response->successful()) {
                // Success
                $delivery->update([
                    'status' => 'delivered',
                    'delivered_at' => now(),
                    'last_http_status' => $httpStatus,
                    'last_duration_ms' => $durationMs,
                    'last_error' => null,
                    'locked_until' => null,
                ]);

                if ($endpoint->consecutive_failures > 0) {
                    $endpoint->update(['consecutive_failures' => 0]);
                }
                return;
            }

            // HTTP 410 Gone handling
            if ($httpStatus === 410) {
                $endpoint->update([
                    'is_active' => false,
                    'disabled_at' => now(),
                    'disabled_reason' => 'Endpoint responded with HTTP 410 Gone',
                ]);

                $delivery->update([
                    'status' => 'failed',
                    'last_http_status' => 410,
                    'last_duration_ms' => $durationMs,
                    'last_error' => 'Endpoint responded with HTTP 410 Gone',
                    'locked_until' => null,
                ]);
                return;
            }

            $error = "HTTP status {$httpStatus}";
        } catch (Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startTime) * 1000);
            $error = substr($e->getMessage(), 0, 300);
        }

        $this->handleFailure($delivery, $endpoint, $httpStatus, $durationMs, $error);
    }

    private function handleFailure(
        WebhookDelivery $delivery,
        WebhookEndpoint $endpoint,
        ?int $httpStatus,
        int $durationMs,
        string $error
    ): void {
        $delivery->attempts++;
        $maxAttempts = (int) config('integrations.webhooks.max_attempts', 6);
        $disableThreshold = (int) config('integrations.webhooks.disable_after_consecutive_failures', 20);

        // Sanitize error (mask any potential secret leakage)
        $redactor = new \App\Logging\LogRedactor();
        $safeError = substr((string) $redactor->redact($error), 0, 300);

        // Track endpoint consecutive failures
        $endpoint->increment('consecutive_failures');
        if ($endpoint->consecutive_failures >= $disableThreshold && $endpoint->is_active) {
            $endpoint->update([
                'is_active' => false,
                'disabled_at' => now(),
                'disabled_reason' => "Automatically disabled after {$disableThreshold} consecutive failures",
            ]);

            try {
                app(AlertNotifier::class)->send(
                    'warning',
                    'Webhook Endpoint Disabled',
                    "Webhook endpoint '{$endpoint->name}' was disabled after {$disableThreshold} consecutive delivery failures."
                );
            } catch (Throwable) {
                // Non-blocking
            }
        }

        if ($delivery->attempts >= $maxAttempts) {
            $delivery->update([
                'status' => 'failed',
                'last_http_status' => $httpStatus,
                'last_duration_ms' => $durationMs,
                'last_error' => $safeError,
                'locked_until' => null,
            ]);
            return;
        }

        // Backoff schedule: 1m, 5m, 30m, 2h, 6h with +/- 10% jitter
        $baseSeconds = match ($delivery->attempts) {
            1 => 60,
            2 => 300,
            3 => 1800,
            4 => 7200,
            default => 21600,
        };

        $jitter = (int) ($baseSeconds * (random_int(-10, 10) / 100));
        $delaySeconds = max(10, $baseSeconds + $jitter);
        $nextAttemptAt = now()->addSeconds($delaySeconds);

        $delivery->update([
            'status' => 'retrying',
            'next_attempt_at' => $nextAttemptAt,
            'last_http_status' => $httpStatus,
            'last_duration_ms' => $durationMs,
            'last_error' => $safeError,
            'locked_until' => null,
        ]);
    }
}
