<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Requests\Admin\Integrations\RotateApiClientSecretRequest;
use App\Http\Resources\Admin\Integrations\ApiClientResource;
use App\Models\Integrations\ApiClient;
use App\Services\AuditLogger;
use App\Services\Integrations\ApiClientService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class RotateApiClientSecretController
{
    public function __invoke(RotateApiClientSecretRequest $request, ApiClient $client): JsonResponse
    {
        $grace = (bool) $request->input('grace', false);

        $result = ApiClientService::rotateClientSecret($client, $grace);
        $fullKey = $result['key'];

        AuditLogger::record(
            'api_client.rotate',
            'api_client',
            $client->id,
            $request->user()?->id,
            ['grace' => $grace]
        );

        $payload = array_merge(
            (new ApiClientResource($client))->resolve(),
            ['key' => $fullKey]
        );

        return ApiResponse::success($payload);
    }
}
