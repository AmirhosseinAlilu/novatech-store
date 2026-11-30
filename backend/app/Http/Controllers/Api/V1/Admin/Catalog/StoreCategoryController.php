<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\CreateCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/admin/categories
 *
 * 201 with the new category.
 */
final class StoreCategoryController extends Controller
{
    public function __invoke(StoreCategoryRequest $request, CreateCategory $createCategory): JsonResponse
    {
        return ApiResponse::created(new CategoryResource($createCategory->execute($request->validated())));
    }
}
