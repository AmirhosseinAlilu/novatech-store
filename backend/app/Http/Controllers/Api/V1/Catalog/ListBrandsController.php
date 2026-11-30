<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ListBrandsRequest;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/brands
 *
 * Active brands, ordered by `sort_order` then name, paginated. See
 * ListCategoriesController for why the category list is not: a brand list is
 * flat and can be long, a category list is a tree that pagination would break.
 */
final class ListBrandsController extends Controller
{
    public function __invoke(ListBrandsRequest $request): JsonResponse
    {
        $perPage = (int) ($request->validated('per_page') ?? config('catalog.pagination.default_per_page'));

        $brands = Brand::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(max(1, min($perPage, (int) config('catalog.pagination.max_per_page'))));

        return ApiResponse::success(
            BrandResource::collection($brands),
            ApiResponse::paginationMeta($brands),
        );
    }
}
