<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Requests\Admin\Integrations\StoreApiClientRequest;
use App\Http\Resources\Admin\Integrations\ApiClientResource;
use App\Services\AuditLogger;
use App\Services\Integrations\ApiClientService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreApiClientController
{
    public function __invoke(StoreApiClientRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $result = ApiClientService::createClient($validated, $user?->id);
        $client = $result['client'];
        $fullKey = $result['key'];

        AuditLogger::record(
            'api_client.create',
            'api_client',
            $client->id,
            $user?->id,
            ['name' => $client->name, 'scopes' => $client->scopes]
        );

        $payload = array_merge(
            (new ApiClientResource($client))->resolve(),
            ['key' => $fullKey]
        );

        return ApiResponse::created($payload);
    }
}
