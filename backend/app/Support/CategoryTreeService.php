<?php

namespace App\Support;

use App\Models\Category;
use Illuminate\Support\Collection;

/**
 * The category tree, flattened into the shapes the storefront actually needs.
 *
 * Categories are stored as an adjacency list — each row knows only its parent.
 * The two questions a storefront asks are always the same: "which ids does this
 * slug cover, including its whole subtree" (the listing's category filter) and
 * "what is the trail back to the root" (the detail page's breadcrumbs). Loading
 * the whole active set once and answering both in PHP is cheaper than two
 * recursive CTEs per request, and the tree is small and human-curated.
 *
 * The set is cached against the catalog cache version — CategoryCacheVersion
 * bumps it whenever an admin writes, so the cache cannot outlive a reparent or
 * a rename.
 *
 * A cycle cannot exist — the category Form Requests walk the proposed ancestor
 * chain before accepting a parent — so the walks are bounded only by the
 * configured depth as a belt-and-braces guard.
 */
final class CategoryTreeService
{
    /**
     * Every active category, indexed by id, with the columns the tree walks
     * need and nothing else.
     *
     * @return Collection<int, Category>
     */
    private function tree(): Collection
    {
        return CacheVersion::remember('catalog', 'categories:active', function (): Collection {
            return Category::query()
                ->active()
                ->get(['id', 'parent_id', 'name', 'slug'])
                ->keyBy('id');
        });
    }

    /**
     * The ids of the category named by $slug and all of its active descendants.
     *
     * Filtering by a parent has to include everything filed beneath it, or a
     * storefront's "Electronics" link shows only the handful of products someone
     * filed directly on it. An unknown or inactive slug yields the empty list,
     * which callers turn into "no rows match" rather than "no filter".
     *
     * @return list<int>
     */
    public function subtreeIds(string $slug): array
    {
        $tree = $this->tree();
        $root = $tree->firstWhere('slug', $slug);

        if ($root === null) {
            return [];
        }

        $ids = [$root->id];
        $frontier = [$root->id];
        $maxDepth = (int) config('catalog.max_category_depth', 32);

        for ($depth = 0; $depth < $maxDepth && $frontier !== []; $depth++) {
            $frontier = $tree->whereIn('parent_id', $frontier)->keys()->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }

    /**
     * The chain from the root down to this category, root first.
     *
     * The breadcrumbs a detail page renders. An inactive ancestor is dropped
     * silently — a live product can sit under a retired parent, and the crumb
     * should not resurrect it.
     *
     * @return list<Category>
     */
    public function ancestorsOf(Category $category): array
    {
        $tree = $this->tree();
        $chain = [];
        $cursor = $category;
        $maxDepth = (int) config('catalog.max_category_depth', 32);

        for ($depth = 0; $depth < $maxDepth; $depth++) {
            $chain[] = $cursor;

            if ($cursor->parent_id === null || ! $tree->has($cursor->parent_id)) {
                break;
            }

            $cursor = $tree->get($cursor->parent_id);
        }

        return array_reverse($chain);
    }
}
