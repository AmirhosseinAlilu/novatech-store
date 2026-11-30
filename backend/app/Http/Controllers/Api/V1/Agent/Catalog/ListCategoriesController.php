<?php

namespace App\Http\Controllers\Api\V1\Agent\Catalog;

use App\Models\Category;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListCategoriesController
{
    /**
     * GET /api/v1/agent/categories
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $limit = min((int) ($validated['limit'] ?? 50), 50);

        $query = Category::query()
            ->where('is_active', true)
            ->withCount('products')
            ->orderBy('sort_order')
            ->limit($limit);

        if (array_key_exists('parent_id', $validated)) {
            $query->where('parent_id', $validated['parent_id']);
        }

        $categories = $query->get()->map(fn (Category $cat) => [
            'id' => $cat->id,
            'name' => $cat->name,
            'slug' => $cat->slug,
            'parent_id' => $cat->parent_id,
            'product_count' => $cat->products_count,
        ]);

        return ApiResponse::success([
            'categories' => $categories,
            'count' => $categories->count(),
        ]);
    }
}
