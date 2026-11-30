<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/categories
 *
 * The admin's category list — a flat, unpaginated set the category manager
 * iterates over. Not the public tree endpoint: the tree is for browsing, this
 * list is for managing (find a row, edit it, attach it to products).
 */
final class ListCategoriesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $categories = Category::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(CategoryResource::collection($categories));
    }
}
