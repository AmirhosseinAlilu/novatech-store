<?php

namespace App\Http\Controllers\Api\V1\Provinces;

use App\Http\Controllers\Controller;
use App\Models\Province;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/provinces/{province}/cities
 *
 * The cities in one province — the dependent select's second level.
 */
final class ListProvinceCitiesController extends Controller
{
    public function __invoke(Province $province): JsonResponse
    {
        return ApiResponse::success(
            $province->cities()->orderBy('name')->get(['id', 'name']),
        );
    }
}
