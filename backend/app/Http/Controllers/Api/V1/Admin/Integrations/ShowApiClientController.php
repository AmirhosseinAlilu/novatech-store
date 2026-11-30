<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Resources\Admin\Integrations\ApiClientResource;
use App\Models\Integrations\ApiClient;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class ShowApiClientController
{
    public function __invoke(ApiClient $client): JsonResponse
    {
        return ApiResponse::success(new ApiClientResource($client));
    }
}
