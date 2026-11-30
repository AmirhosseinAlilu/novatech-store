<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Requests\Admin\Integrations\UpdateWebhookEndpointRequest;
use App\Http\Resources\Admin\Integrations\WebhookEndpointResource;
use App\Models\Integrations\WebhookEndpoint;
use App\Services\AuditLogger;
use App\Services\Integrations\WebhookUrlGuard;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class UpdateWebhookEndpointController
{
    public function __invoke(UpdateWebhookEndpointRequest $request, WebhookEndpoint $endpoint): JsonResponse
    {
        $validated = $request->validated();

        if (isset($validated['url']) && $validated['url'] !== $endpoint->url) {
            $guard = WebhookUrlGuard::validate($validated['url']);
            if (! $guard['valid']) {
                throw ValidationException::withMessages([
                    'url' => ["Invalid webhook URL: {$guard['error']}"],
                ]);
            }
        }

        $endpoint->fill($validated);
        $endpoint->save();

        AuditLogger::record(
            'webhook_endpoint.update',
            'webhook_endpoint',
            $endpoint->id,
            $request->user()?->id,
            ['updated_fields' => array_keys($validated)]
        );

        return ApiResponse::success(new WebhookEndpointResource($endpoint));
    }
}
