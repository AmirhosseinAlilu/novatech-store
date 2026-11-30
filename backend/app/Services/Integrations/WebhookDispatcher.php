<?php

namespace App\Services\Integrations;

use App\Models\Integrations\WebhookDelivery;
use App\Models\Integrations\WebhookEndpoint;
use App\Services\Settings\SettingService;
use Illuminate\Support\Str;

final class WebhookDispatcher
{
    /**
     * Queue outbound deliveries for an event across all subscribed active endpoints.
     *
     * @param array<string, mixed> $payloadData
     * @return list<WebhookDelivery>
     */
    public static function dispatch(string $eventType, array $payloadData): array
    {
        // 1. Isolation & Kill Switch: never dispatch if integrations are disabled
        if (! SettingService::isIntegrationsEnabled()) {
            return [];
        }

        $endpoints = WebhookEndpoint::query()
            ->where('is_active', true)
            ->get();

        $deliveries = [];
        $eventId = (string) Str::uuid();

        foreach ($endpoints as $endpoint) {
            if (! $endpoint->isSubscribedTo($eventType)) {
                continue;
            }

            // Build minimized envelope
            $envelope = WebhookEventMapper::buildEnvelope($eventId, $eventType, $payloadData);

            $delivery = WebhookDelivery::create([
                'endpoint_id' => $endpoint->id,
                'event_id' => $eventId,
                'event_type' => $eventType,
                'payload' => $envelope,
                'status' => 'pending',
                'attempts' => 0,
                'origin' => 'auto',
                'next_attempt_at' => now(),
            ]);

            $deliveries[] = $delivery;
        }

        return $deliveries;
    }
}
