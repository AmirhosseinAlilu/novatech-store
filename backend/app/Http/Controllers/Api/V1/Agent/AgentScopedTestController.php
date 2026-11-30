<?php

namespace App\Http\Controllers\Api\V1\Agent;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class AgentScopedTestController
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success(['scoped' => true]);
    }
}
