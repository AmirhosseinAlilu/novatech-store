<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Support\ApiResponse;
use App\Support\CacheVersion;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/categories/{slug}
 *
 * One active category, with its active children. The products filed under it
 * are not embedded here: a category's products are a paginated, filterable
 * collection, and `/api/v1/products?category={slug}` is the endpoint that
 * already serves them properly.
 *
 * The lookup is by slug rather than by implicit route binding, so the record
 * can be constrained at the same time it is fetched. An inactive or
 * soft-deleted category is a 404, identical to one that never existed.
 *
 * Caches the resolved category payload under the versioned 'catalog' cache namespace.
 */
final class ShowCategoryController extends Controller
{
    public function __invoke(string $slug): JsonResponse
    {
        $cached = CacheVersion::remember('catalog', "category:show:{$slug}", function () use ($slug): ?array {
            $category = Category::query()
                ->active()
                ->where('slug', $slug)
                ->with(['children' => fn ($children) => $children->active()->orderBy('sort_order')->orderBy('name')])
                ->first();

            if ($category === null) {
                return null;
            }

            return (new CategoryResource($category))->resolve();
        });

        if ($cached === null) {
            abort(404);
        }

        return ApiResponse::success($cached);
    }
}
