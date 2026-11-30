<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Resources\Admin\Integrations\WebhookEndpointResource;
use App\Models\Integrations\WebhookEndpoint;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListWebhookEndpointsController
{
    public function __invoke(Request $request): JsonResponse
    {
        $endpoints = WebhookEndpoint::query()
            ->latest('id')
            ->paginate(20);

        return ApiResponse::success(
            WebhookEndpointResource::collection($endpoints),
            ApiResponse::paginationMeta($endpoints)
        );
    }
}
