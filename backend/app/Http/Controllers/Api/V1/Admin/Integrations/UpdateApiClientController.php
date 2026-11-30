<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Requests\Admin\Integrations\UpdateApiClientRequest;
use App\Http\Resources\Admin\Integrations\ApiClientResource;
use App\Models\Integrations\ApiClient;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class UpdateApiClientController
{
    public function __invoke(UpdateApiClientRequest $request, ApiClient $client): JsonResponse
    {
        $validated = $request->validated();

        $client->fill($validated);
        $client->save();

        AuditLogger::record(
            'api_client.update',
            'api_client',
            $client->id,
            $request->user()?->id,
            ['updated_fields' => array_keys($validated)]
        );

        return ApiResponse::success(new ApiClientResource($client));
    }
}
