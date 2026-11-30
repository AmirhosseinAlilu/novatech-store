<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Resources\Admin\Integrations\ApiClientResource;
use App\Models\Integrations\ApiClient;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListApiClientsController
{
    public function __invoke(Request $request): JsonResponse
    {
        $clients = ApiClient::query()
            ->latest('id')
            ->paginate(20);

        return ApiResponse::success(
            ApiClientResource::collection($clients),
            ApiResponse::paginationMeta($clients)
        );
    }
}
