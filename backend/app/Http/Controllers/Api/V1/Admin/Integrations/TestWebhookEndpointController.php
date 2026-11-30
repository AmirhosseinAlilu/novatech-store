<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Models\Integrations\WebhookEndpoint;
use App\Services\Integrations\WebhookEventMapper;
use App\Services\Integrations\WebhookSigner;
use App\Services\Integrations\WebhookUrlGuard;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

final class TestWebhookEndpointController
{
    public function __invoke(WebhookEndpoint $endpoint): JsonResponse
    {
        $guard = WebhookUrlGuard::validate($endpoint->url);
        if (! $guard['valid']) {
            return ApiResponse::error(
                'SSRF_BLOCKED',
                "Webhook URL is blocked: {$guard['error']}",
                422
            );
        }

        $eventId = (string) Str::uuid();
        $envelope = WebhookEventMapper::buildEnvelope($eventId, 'ping', [
            'message' => 'Test webhook delivery from NovaTech Store',
            'timestamp' => now()->toIso8601ZuluString(),
        ]);

        $rawBody = json_encode($envelope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $timestamp = time();

        $signatureHeader = WebhookSigner::sign($rawBody, $timestamp, $endpoint->secret);

        $headers = [
            'Content-Type' => 'application/json',
            'User-Agent' => 'ShopWebhooks/1',
            'X-Shop-Event-Id' => $eventId,
            'X-Shop-Event-Type' => 'ping',
            'X-Shop-Timestamp' => (string) $timestamp,
            'X-Shop-Signature' => $signatureHeader,
        ];

        $host = $guard['host'];
        $port = $guard['port'];
        $ip = $guard['resolved_ip'];

        $startTime = microtime(true);

        try {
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
            $status = $response->status();
            $success = $response->successful();

            return ApiResponse::success([
                'success' => $success,
                'http_status' => $status,
                'duration_ms' => $durationMs,
                'error' => $success ? null : "Server responded with HTTP {$status}",
            ]);
        } catch (Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startTime) * 1000);
            return ApiResponse::success([
                'success' => false,
                'http_status' => null,
                'duration_ms' => $durationMs,
                'error' => substr($e->getMessage(), 0, 300),
            ]);
        }
    }
}
