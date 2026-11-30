<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\UpdateCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/v1/admin/categories/{category}
 *
 * 200 with the updated category.
 */
final class UpdateCategoryController extends Controller
{
    public function __invoke(UpdateCategoryRequest $request, Category $category, UpdateCategory $updateCategory): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($updateCategory->execute($category, $request->validated())));
    }
}
