<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/brands
 *
 * The admin's brand list — sorted for a management table, not a storefront
 * select. No pagination: a brand dictionary is small enough to show whole.
 */
final class ListBrandsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $brands = Brand::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(BrandResource::collection($brands));
    }
}
