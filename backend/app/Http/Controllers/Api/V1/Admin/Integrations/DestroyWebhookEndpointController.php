<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Resources\Admin\Integrations\WebhookEndpointResource;
use App\Models\Integrations\WebhookEndpoint;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DestroyWebhookEndpointController
{
    public function __invoke(Request $request, WebhookEndpoint $endpoint): JsonResponse
    {
        $endpoint->update([
            'is_active' => false,
            'disabled_at' => now(),
            'disabled_reason' => 'Deactivated by admin',
        ]);

        AuditLogger::record(
            'webhook_endpoint.deactivate',
            'webhook_endpoint',
            $endpoint->id,
            $request->user()?->id,
            ['name' => $endpoint->name]
        );

        return ApiResponse::success(new WebhookEndpointResource($endpoint));
    }
}
