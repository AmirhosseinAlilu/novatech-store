<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\CreateBrand;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreBrandRequest;
use App\Http\Resources\BrandResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/admin/brands
 *
 * 201 with the new brand.
 */
final class StoreBrandController extends Controller
{
    public function __invoke(StoreBrandRequest $request, CreateBrand $createBrand): JsonResponse
    {
        return ApiResponse::created(new BrandResource($createBrand->execute($request->validated())));
    }
}
