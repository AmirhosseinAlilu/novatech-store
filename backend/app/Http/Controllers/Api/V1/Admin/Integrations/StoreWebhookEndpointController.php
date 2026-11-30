<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Requests\Admin\Integrations\StoreWebhookEndpointRequest;
use App\Http\Resources\Admin\Integrations\WebhookEndpointResource;
use App\Models\Integrations\WebhookEndpoint;
use App\Services\AuditLogger;
use App\Services\Integrations\WebhookSigner;
use App\Services\Integrations\WebhookUrlGuard;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class StoreWebhookEndpointController
{
    public function __invoke(StoreWebhookEndpointRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $url = $validated['url'];

        // Validate URL against SSRF
        $guard = WebhookUrlGuard::validate($url);
        if (! $guard['valid']) {
            throw ValidationException::withMessages([
                'url' => ["Invalid webhook URL: {$guard['error']}"],
            ]);
        }

        $secret = WebhookSigner::generateSecret();

        $endpoint = WebhookEndpoint::create([
            'name' => $validated['name'],
            'url' => $url,
            'secret' => $secret,
            'events' => array_values(array_unique($validated['events'])),
            'include_contact' => (bool) ($validated['include_contact'] ?? false),
            'is_active' => true,
            'created_by' => $request->user()?->id,
        ]);

        AuditLogger::record(
            'webhook_endpoint.create',
            'webhook_endpoint',
            $endpoint->id,
            $request->user()?->id,
            ['name' => $endpoint->name, 'url' => $endpoint->url, 'events' => $endpoint->events]
        );

        $payload = array_merge(
            (new WebhookEndpointResource($endpoint))->resolve(),
            ['secret' => $secret]
        );

        return ApiResponse::created($payload);
    }
}
