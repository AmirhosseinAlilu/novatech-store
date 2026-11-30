<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Actions\Catalog\DeleteCategory;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * DELETE /api/v1/admin/categories/{category}
 *
 * 200 with null data once the category is gone.
 */
final class DestroyCategoryController extends Controller
{
    public function __invoke(Category $category, DeleteCategory $deleteCategory): JsonResponse
    {
        $deleteCategory->execute($category);

        return ApiResponse::success(null);
    }
}
