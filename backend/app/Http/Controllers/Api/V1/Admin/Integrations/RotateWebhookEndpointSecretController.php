<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Requests\Admin\Integrations\RotateWebhookEndpointSecretRequest;
use App\Http\Resources\Admin\Integrations\WebhookEndpointResource;
use App\Models\Integrations\WebhookEndpoint;
use App\Services\AuditLogger;
use App\Services\Integrations\WebhookSigner;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class RotateWebhookEndpointSecretController
{
    public function __invoke(RotateWebhookEndpointSecretRequest $request, WebhookEndpoint $endpoint): JsonResponse
    {
        $grace = (bool) $request->input('grace', false);
        $newSecret = WebhookSigner::generateSecret();

        if ($grace) {
            $endpoint->previous_secret = $endpoint->secret;
            $endpoint->previous_secret_expires_at = now()->addHours(24);
        } else {
            $endpoint->previous_secret = null;
            $endpoint->previous_secret_expires_at = null;
        }

        $endpoint->secret = $newSecret;
        $endpoint->save();

        AuditLogger::record(
            'webhook_endpoint.rotate_secret',
            'webhook_endpoint',
            $endpoint->id,
            $request->user()?->id,
            ['grace' => $grace]
        );

        $payload = array_merge(
            (new WebhookEndpointResource($endpoint))->resolve(),
            ['secret' => $newSecret]
        );

        return ApiResponse::success($payload);
    }
}
