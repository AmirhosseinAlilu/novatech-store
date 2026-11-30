<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations;

use App\Http\Resources\Admin\Integrations\ApiClientResource;
use App\Models\Integrations\ApiClient;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RevokeApiClientController
{
    public function __invoke(Request $request, ApiClient $client): JsonResponse
    {
        $client->update([
            'is_active' => false,
            'expires_at' => now(),
        ]);

        AuditLogger::record(
            'api_client.revoke',
            'api_client',
            $client->id,
            $request->user()?->id,
            ['reason' => 'revoked_by_admin']
        );

        return ApiResponse::success(new ApiClientResource($client));
    }
}
