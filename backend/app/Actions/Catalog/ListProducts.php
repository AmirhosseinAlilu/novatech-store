<?php

namespace App\Actions\Catalog;

use App\Contracts\ProductSearchEngine;
use App\Enums\ProductSort;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\DatabaseProductSearchEngine;
use App\Services\Catalog\SearchEngineManager;
use App\Support\CacheVersion;
use App\Support\CategoryTreeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The public product listing: which products a customer may see, in what order.
 *
 * Phase 5 turned this from "Phase 4's list plus a search input" into the
 * storefront's workhorse — every clause a catalogue page can combine lands here:
 *
 *   - visibility: `published()` first, unconditionally, so a draft or archived
 *     product never reaches the query;
 *   - taxonomy:  category subtree via CategoryTreeService, brand by slug;
 *   - pricing:   the denormalised min/max/discount columns Phase 5 added, so a
 *     price filter or sort is an indexed range scan, not a per-row subquery;
 *   - attributes: AND across attributes, OR within one — `whereExists` over the
 *     pivots, dynamic from the `is_filterable` dictionary;
 *   - search:    delegated to ProductSearchEngine, whose ranked id list is
 *     intersected here rather than re-scored;
 *   - sorting:   the ProductSort enum's own (column, direction) pairs with `id`
 *     as the deterministic tail;
 *   - caching:   keyed under the catalog cache version with a stable hash of
 *     the filter set — same filters in different order hit the same entry.
 *
 * A page still costs a bounded number of queries — one for the ids, one for the
 * count, one each for brand/category/primary image — regardless of how many
 * filters are stacked on.
 */
final class ListProducts
{
    /** @var list<int> */
    private array $searchCandidateIds = [];

    private bool $isCandidateCapped = false;

    public function __construct(
        private readonly ProductSearchEngine $search,
        private readonly CategoryTreeService $categories,
    ) {}

    public function isTotalCapped(): bool
    {
        return $this->isCandidateCapped;
    }

    /**
     * @param  array{
     *     q?: string|null,
     *     category?: string|null,
     *     brand?: string|null,
     *     price_min?: int|null,
     *     price_max?: int|null,
     *     min_discount?: int|null,
     *     in_stock?: bool|null,
     *     min_rating?: int|null,
     *     attr?: array<string, list<string>>,
     *     sort?: string|null,
     *     page?: int,
     *     per_page?: int,
     * }  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    public function execute(array $filters): LengthAwarePaginator
    {
        $cacheKey = $this->cacheKey($filters);
        $hasSearch = ! empty($filters['q']);

        // A listing without a search term is cacheable — the same filters asked
        // twice produce the same page. A search is deliberately uncached: the
        // term is user-generated text with unbounded variety, so the cache would
        // fill with one-hit entries instead of paying anything off.
        if ($hasSearch) {
            return $this->runQuery($filters);
        }

        return CacheVersion::remember('catalog', $cacheKey, function () use ($filters) {
            return $this->runQuery($filters);
        });
    }

    /**
     * Execute the listing query directly without caching the Eloquent paginator.
     *
     * Used by controllers that cache the already-resolved JSON payload so warm
     * hits skip Eloquent model hydration and API Resource transformation.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    public function executeUncached(array $filters): LengthAwarePaginator
    {
        return $this->runQuery($filters);
    }

    /**
     * The canonical cache key for a filter set.
     *
     * Order does not matter — `?brand=a&category=b` and `?category=b&brand=a`
     * are the same listing, so the key is built from the sorted filters, not
     * the query string. Two filters that differ only in ordering hash to the
     * same bucket, which is the whole point of the exercise.
     *
     * @param  array<string, mixed>  $filters
     */
    public function cacheKey(array $filters): string
    {
        // Page is part of the key — a different page is a different listing,
        // and caching "page 1" for every request would serve the wrong rows.
        $canonical = $filters;

        // Attribute filters are nested; sort each value list and the keys so
        // attr[color]=red,blue and attr[color]=blue,red are the same listing.
        if (! empty($canonical['attr']) && is_array($canonical['attr'])) {
            ksort($canonical['attr']);
            foreach ($canonical['attr'] as $slug => $values) {
                $vals = is_array($values) ? $values : [$values];
                sort($vals);
                $canonical['attr'][$slug] = $vals;
            }
        }

        ksort($canonical);

        return 'products:list:'.md5((string) json_encode($canonical));
    }

    /**
     * Cache key for pre-serialized HTTP listing payloads.
     *
     * @param  array<string, mixed>  $filters
     */
    public function httpCacheKey(array $filters): string
    {
        return 'http:'.$this->cacheKey($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    private function runQuery(array $filters): LengthAwarePaginator
    {
        $query = Product::query()
            ->published()
            ->with(['brand:id,name,slug', 'categories:id,name,slug,parent_id', 'primaryImage'])
            ->select('products.*')
            ->selectSub(
                ProductVariant::query()
                    ->select('id')
                    ->whereColumn('product_id', 'products.id')
                    ->where('is_default', true)
                    ->limit(1),
                'default_variant_id',
            );

        $this->applyFilters($query, $filters);
        $this->applySort($query, $filters);

        $page = max(1, (int) ($filters['page'] ?? 1));

        return $query->paginate($this->perPage($filters), ['*'], 'page', $page);
    }

    /**
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['category'])) {
            $ids = $this->categories->subtreeIds((string) $filters['category']);

            if ($ids === []) {
                // A slug that exists but has no active subtree still constrains
                // to nothing — same outcome as an unknown slug, and cheaper
                // than letting the taxonomy through.
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('categories', function (Builder $c) use ($ids): void {
                    $c->whereIn('categories.id', $ids);
                });
            }
        }

        if (! empty($filters['brand'])) {
            $slugs = array_filter(explode(',', (string) $filters['brand']));
            $query->whereHas('brand', function (Builder $b) use ($slugs): void {
                $b->whereIn('brands.slug', $slugs);
            });
        }

        // The range is against the product's own floor: a product priced
        // 100–200 must satisfy "min ≥ 150" through its ceiling, not its floor.
        if (isset($filters['price_min']) || isset($filters['price_max'])) {
            if (isset($filters['price_min']) && isset($filters['price_max'])) {
                $query->whereBetween('min_price_cents', [(int) $filters['price_min'], (int) $filters['price_max']]);
            } elseif (isset($filters['price_min'])) {
                $query->where('max_price_cents', '>=', (int) $filters['price_min']);
            } else {
                $query->where('min_price_cents', '<=', (int) $filters['price_max']);
            }
        }

        if (! empty($filters['min_discount'])) {
            $query->where('max_discount_percent', '>=', (int) $filters['min_discount']);
        }

        if (array_key_exists('in_stock', $filters) && $filters['in_stock'] !== null) {
            $query->where('is_in_stock', (bool) $filters['in_stock']);
        }

        if (! empty($filters['min_rating'])) {
            $query->where('rating_avg', '>=', (int) $filters['min_rating'] * 10);
        }

        $this->applyAttributeFilters($query, $filters['attr'] ?? []);

        if (! empty($filters['q'])) {
            $candidateLimit = (int) config('search.candidate_limit', 1000);
            $ids = $this->search->search((string) $filters['q'], $candidateLimit);
            $this->searchCandidateIds = $ids;
            $this->isCandidateCapped = count($ids) >= $candidateLimit;

            if ($ids === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('products.id', $ids);
            }
        }
    }

    /**
     * AND across attributes, OR within one.
     *
     * Each `attr[<slug>]=v1,v2` becomes one whereExists over the variant→value
     * pivot, so a product must carry *a* variant matching each named attribute
     * and *any* of its values — "blue or green" inside colour, but "colour AND
     * size" between the two.
     *
     * The attribute slugs are looked up in the dictionary first so an unknown
     * or non-filterable slug yields an empty id list, which the exists clause
     * turns into no matches. Values are resolved to ids for the same reason —
     * a misspelt value cannot widen a filter into nothing.
     *
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $attributeFilters
     */
    private function applyAttributeFilters(Builder $query, array $attributeFilters): void
    {
        if ($attributeFilters === []) {
            return;
        }

        // Only filterable attributes may appear — the dictionary decides which
        // of its entries the storefront may filter on, not the request.
        $attributes = Attribute::query()
            ->where('is_filterable', true)
            ->whereIn('slug', array_keys($attributeFilters))
            ->get(['id', 'slug'])
            ->keyBy('slug');

        foreach ($attributeFilters as $slug => $values) {
            $attribute = $attributes->get($slug);
            if ($attribute === null) {
                // Unknown or non-filterable attribute → no products match. An
                // ignored filter that still runs would silently widen results.
                $query->whereRaw('1 = 0');

                return;
            }

            $valueList = is_array($values) ? $values : explode(',', (string) $values);
            $valueIds = AttributeValue::query()
                ->where('attribute_id', $attribute->id)
                ->whereIn('slug', $valueList)
                ->pluck('id');

            if ($valueIds->isEmpty()) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->whereExists(function ($sub) use ($valueIds): void {
                $sub->select(DB::raw(1))
                    ->from('product_variants')
                    ->join('variant_attribute_values', 'variant_attribute_values.product_variant_id', '=', 'product_variants.id')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->whereNull('product_variants.deleted_at')
                    ->where('product_variants.is_active', true)
                    ->whereIn('variant_attribute_values.attribute_value_id', $valueIds);
            });
        }
    }

    /**
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applySort(Builder $query, array $filters): void
    {
        $sort = ProductSort::tryFrom((string) ($filters['sort'] ?? '')) ?? ProductSort::default();

        // relevance only means something when a term is being ranked; without a
        // `q` it falls back to the default rather than answering 422 for a sort
        // a human may reasonably pick.
        if ($sort === ProductSort::Relevance) {
            if (empty($filters['q'])) {
                $sort = ProductSort::default();
            } elseif (! empty($this->searchCandidateIds) && ! ($this->search instanceof DatabaseProductSearchEngine)) {
                if ($this->search instanceof SearchEngineManager && $this->search->getActiveEngineName() === 'database') {
                    [$sql, $bindings] = $this->search->relevanceOrderBy((string) $filters['q']);
                    if ($sql !== null) {
                        $query->orderByRaw($sql, $bindings);

                        return;
                    }
                } else {
                    $rawSql = sprintf('FIELD(products.id, %s)', implode(',', array_fill(0, count($this->searchCandidateIds), '?')));
                    $query->orderByRaw($rawSql, $this->searchCandidateIds);

                    return;
                }
                $sort = ProductSort::default();
            } elseif ($this->search instanceof DatabaseProductSearchEngine) {
                [$sql, $bindings] = $this->search->relevanceOrderBy((string) $filters['q']);
                if ($sql !== null) {
                    $query->orderByRaw($sql, $bindings);

                    return;
                }
                $sort = ProductSort::default();
            } else {
                $sort = ProductSort::default();
            }
        }

        foreach ($sort->orderBy() as [$column, $direction]) {
            $query->orderBy($column, $direction);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function perPage(array $filters): int
    {
        $default = (int) config('catalog.pagination.default_per_page');
        $maximum = (int) config('catalog.pagination.max_per_page');
        $requested = (int) ($filters['per_page'] ?? $default);

        return max(1, min($requested, $maximum));
    }
}
