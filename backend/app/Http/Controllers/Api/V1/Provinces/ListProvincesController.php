<?php

namespace App\Http\Controllers\Api\V1\Provinces;

use App\Http\Controllers\Controller;
use App\Models\Province;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/provinces
 *
 * States/provinces for the address form — a small, static list, cached hard
 * because provinces do not change.
 */
final class ListProvincesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $provinces = Province::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return ApiResponse::success($provinces);
    }
}
