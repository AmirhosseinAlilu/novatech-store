<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/brands/{slug}
 *
 * The brand's products are served by `/api/v1/products?brand={slug}`, which
 * paginates and filters them properly, rather than being embedded here.
 *
 * An inactive or soft-deleted brand is a 404, the same as one that never
 * existed.
 */
final class ShowBrandController extends Controller
{
    public function __invoke(string $slug): JsonResponse
    {
        $brand = Brand::query()
            ->active()
            ->where('slug', $slug)
            ->firstOrFail();

        return ApiResponse::success(new BrandResource($brand));
    }
}
