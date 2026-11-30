<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Resources\Admin\Integrations\WebhookDeliveryResource;
use App\Models\Integrations\WebhookDelivery;
use App\Models\Integrations\WebhookEndpoint;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListWebhookDeliveriesController
{
    public function __invoke(Request $request, WebhookEndpoint $endpoint): JsonResponse
    {
        $query = $endpoint->deliveries()->latest('id');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('event_type')) {
            $query->where('event_type', (string) $request->input('event_type'));
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->input('date_to'));
        }

        $deliveries = $query->paginate(25);

        return ApiResponse::success(
            WebhookDeliveryResource::collection($deliveries),
            ApiResponse::paginationMeta($deliveries)
        );
    }
}
