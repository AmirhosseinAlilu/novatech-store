<?php

namespace App\Http\Controllers\Api\V1\Agent\Tools;

use App\Services\Integrations\AgentToolCatalog;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class ToolCatalogController
{
    /**
     * GET /api/v1/agent/tools
     */
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'tools' => array_values(AgentToolCatalog::all()),
        ]);
    }
}
