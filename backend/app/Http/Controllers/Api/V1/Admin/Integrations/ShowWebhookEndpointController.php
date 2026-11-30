<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Resources\Admin\Integrations\WebhookEndpointResource;
use App\Models\Integrations\WebhookEndpoint;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class ShowWebhookEndpointController
{
    public function __invoke(WebhookEndpoint $endpoint): JsonResponse
    {
        return ApiResponse::success(new WebhookEndpointResource($endpoint));
    }
}
