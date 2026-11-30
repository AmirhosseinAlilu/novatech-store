<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\UpdateBrand;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\UpdateBrandRequest;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/v1/admin/brands/{brand}
 *
 * 200 with the updated brand.
 */
final class UpdateBrandController extends Controller
{
    public function __invoke(UpdateBrandRequest $request, Brand $brand, UpdateBrand $updateBrand): JsonResponse
    {
        return ApiResponse::success(new BrandResource($updateBrand->execute($brand, $request->validated())));
    }
}
