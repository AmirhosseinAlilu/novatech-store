<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\DeleteBrand;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * DELETE /api/v1/admin/brands/{brand}
 *
 * 200 with null data once the brand is gone.
 */
final class DestroyBrandController extends Controller
{
    public function __invoke(Brand $brand, DeleteBrand $deleteBrand): JsonResponse
    {
        $deleteBrand->execute($brand);

        return ApiResponse::success(null);
    }
}
