<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Support\ApiResponse;
use App\Support\CacheVersion;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/categories
 *
 * The storefront's navigation tree: active categories only, ordered by
 * `sort_order` then name, nested to whatever depth the catalogue uses.
 *
 * This is the one collection endpoint that is not paginated, and the reason is
 * structural rather than an exception to the rule. A category tree is a
 * hierarchy; splitting it across pages would cut children away from the parents
 * a client needs in order to render them, so `page` would produce a response
 * the caller cannot use. Categories are human-curated and few, and the whole
 * active set is fetched in a single query — the cost a page limit exists to
 * bound does not exist here. Brands, which are a flat list, are paginated.
 *
 * A category is shown only when it and every ancestor above it is active: an
 * active child filed under a retired parent is unreachable in the tree and is
 * therefore omitted, which is what a "hidden parent" ought to mean.
 */
final class ListCategoriesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $cached = CacheVersion::remember('catalog', 'categories:public_tree', function (): array {
            $categories = Category::query()
                ->active()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            $tree = CategoryResource::tree($categories);

            return [
                'tree' => $tree,
                'total' => self::countNodes($tree),
            ];
        });

        return ApiResponse::success($cached['tree'], ['total' => $cached['total']]);
    }

    /**
     * How many categories the response actually contains.
     *
     * Not `$categories->count()`. An active child filed under a retired parent
     * is withheld from the tree, so the rows fetched and the nodes served are
     * not the same number — and `total` means the second one everywhere else in
     * this API. Counting the query result here would report categories the
     * caller cannot see.
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    private static function countNodes(array $nodes): int
    {
        return array_sum(array_map(
            fn (array $node): int => 1 + self::countNodes($node['children']),
            $nodes,
        ));
    }
}
