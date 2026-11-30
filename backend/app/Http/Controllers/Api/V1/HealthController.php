<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Liveness probe for the API foundation.
 *
 * Deliberately has no dependencies: if Laravel can boot, route the request,
 * and render the response envelope, this returns 200. Dependency health
 * (database, cache) is covered by the test suite, not by this endpoint.
 */
final class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success(['status' => 'ok']);
    }
}
