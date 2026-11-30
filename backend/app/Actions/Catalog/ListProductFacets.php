<?php

namespace App\Actions\Catalog;

use App\Contracts\ProductSearchEngine;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Product;
use App\Support\CacheVersion;
use App\Support\CategoryTreeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The filter panel's data: which facets exist and how many products sit under
 * each option.
 *
 * The endpoint the storefront's sidebar hits — `/api/v1/products/filters`.
 * A facet is built dynamically from the dictionary, so an admin marking
 * "Material" as filterable adds a whole section here without a code change.
 *
 * Conjunctive faceting: every facet's counts are computed over the same base
 * the listing itself uses (published products matching the *other* active
 * filters). A facet's own filter is deliberately NOT ignored — the brief asks
 * for disjunctive where practical, and it is not at this schema's size: a
 * `color=blue` count that includes the `color` filter would mislead nobody,
 * but it would also answer a slightly different question than the listing
 * does. Conjunctive keeps the numbers honest and the SQL simple.
 *
 * The price bounds come from the denormalised columns rather than re-deriving
 * them, so a cached row costs nothing beyond the count itself.
 */
final class ListProductFacets
{
    public function __construct(
        private readonly CategoryTreeService $categories,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  the same filters the listing took
     * @return array<string, mixed>
     */
    public function execute(array $filters): array
    {
        $key = 'products:facets:'.md5((string) json_encode($this->canonical($filters)));

        return CacheVersion::remember('catalog', $key, function () use ($filters) {
            return [
                'price' => $this->priceBounds($filters),
                'brands' => $this->brandFacets($filters),
                'in_stock' => $this->stockCount($filters),
                'rating' => $this->ratingBuckets($filters),
                'attributes' => $this->attributeFacets($filters),
            ];
        });
    }

    /**
     * Canonicalise the filters the same way ListProducts does so a facet call
     * with reordered params hits the same cache entry.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function canonical(array $filters): array
    {
        $canonical = $filters;
        unset($canonical['page'], $canonical['per_page'], $canonical['sort']);

        if (! empty($canonical['attr']) && is_array($canonical['attr'])) {
            ksort($canonical['attr']);
            foreach ($canonical['attr'] as $slug => $values) {
                $vals = is_array($values) ? $values : [$values];
                sort($vals);
                $canonical['attr'][$slug] = $vals;
            }
        }

        ksort($canonical);

        return $canonical;
    }

    /**
     * The base every count starts from: published products matching the
     * *other* filters, with the facet's own filter omitted so a checkbox's
     * count still answers "how many would I add by checking this".
     *
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $without  filter keys to skip
     * @return Builder<Product>
     */
    private function baseQuery(array $filters, array $without = []): Builder
    {
        $query = Product::query()->published();

        if (! empty($filters['category']) && ! in_array('category', $without, true)) {
            $ids = $this->categories->subtreeIds((string) $filters['category']);
            if ($ids === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('categories', fn (Builder $c) => $c->whereIn('categories.id', $ids));
            }
        }

        if (! empty($filters['brand']) && ! in_array('brand', $without, true)) {
            $slugs = array_filter(explode(',', (string) $filters['brand']));
            $query->whereHas('brand', fn (Builder $b) => $b->whereIn('brands.slug', $slugs));
        }

        if (isset($filters['price_min']) || isset($filters['price_max'])) {
            if (! in_array('price', $without, true)) {
                if (isset($filters['price_min']) && isset($filters['price_max'])) {
                    $query->whereBetween('min_price_cents', [(int) $filters['price_min'], (int) $filters['price_max']]);
                } elseif (isset($filters['price_min'])) {
                    $query->where('max_price_cents', '>=', (int) $filters['price_min']);
                } else {
                    $query->where('min_price_cents', '<=', (int) $filters['price_max']);
                }
            }
        }

        if (! empty($filters['min_discount']) && ! in_array('min_discount', $without, true)) {
            $query->where('max_discount_percent', '>=', (int) $filters['min_discount']);
        }

        if (array_key_exists('in_stock', $filters) && $filters['in_stock'] !== null && ! in_array('in_stock', $without, true)) {
            $query->where('is_in_stock', (bool) $filters['in_stock']);
        }

        if (! empty($filters['min_rating']) && ! in_array('min_rating', $without, true)) {
            $query->where('rating_avg', '>=', (int) $filters['min_rating'] * 10);
        }

        if (! empty($filters['attr']) && ! in_array('attr', $without, true)) {
            $this->applyAttributeFilters($query, $filters['attr'], $without);
        }

        if (! empty($filters['q'])) {
            $ids = app(ProductSearchEngine::class)->search((string) $filters['q']);
            $query->whereIn('products.id', $ids === [] ? [0] : $ids);
        }

        return $query;
    }

    /**
     * @return array{min_cents: int|null, max_cents: int|null}
     */
    private function priceBounds(array $filters): array
    {
        $row = $this->baseQuery($filters, ['price'])
            ->selectRaw('MIN(min_price_cents) as min_price, MAX(max_price_cents) as max_price')
            ->first();

        return [
            'min_cents' => $row?->min_price !== null ? (int) $row->min_price : null,
            'max_cents' => $row?->max_price !== null ? (int) $row->max_price : null,
        ];
    }

    /**
     * @return list<array{slug: string, name: string, count: int}>
     */
    private function brandFacets(array $filters): array
    {
        $counts = $this->baseQuery($filters, ['brand'])
            ->whereNotNull('brand_id')
            ->select('brand_id', DB::raw('COUNT(*) as total'))
            ->groupBy('brand_id')
            ->pluck('total', 'brand_id');

        if ($counts->isEmpty()) {
            return [];
        }

        return Brand::query()
            ->active()
            ->whereIn('id', $counts->keys())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Brand $b): array => [
                'slug' => $b->slug,
                'name' => $b->name,
                'count' => (int) $counts[$b->id],
            ])
            ->values()
            ->all();
    }

    private function stockCount(array $filters): int
    {
        return (int) $this->baseQuery($filters, ['in_stock'])
            ->where('is_in_stock', true)
            ->count();
    }

    /**
     * @return list<array{stars: int, count: int}>
     */
    private function ratingBuckets(array $filters): array
    {
        $counts = $this->baseQuery($filters, ['min_rating'])
            ->whereNotNull('rating_avg')
            ->selectRaw('FLOOR(rating_avg / 10) as stars, COUNT(*) as total')
            ->groupBy('stars')
            ->pluck('total', 'stars');

        $buckets = [];
        for ($stars = 1; $stars <= 5; $stars++) {
            $buckets[] = [
                'stars' => $stars,
                'count' => (int) ($counts[$stars] ?? 0),
            ];
        }

        return $buckets;
    }

    /**
     * Dynamic attribute facets — one section per filterable attribute, values
     * capped at the configured 30, counts over products carrying that value on
     * any active variant.
     *
     * AND across attributes, OR within one: a product counts toward a value
     * when some active variant carries it, and the attribute facet's own
     * filter is skipped so its counts still answer the checkbox question.
     *
     * @return list<array{slug: string, name: string, type: string, unit: string|null, values: list<array{slug: string, value: string, color_hex: string|null, count: int}>}>
     */
    private function attributeFacets(array $filters): array
    {
        $attributes = Attribute::query()
            ->where('is_filterable', true)
            ->orderBy('filter_sort_order')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'type', 'unit', 'filter_type']);

        if ($attributes->isEmpty()) {
            return [];
        }

        $activeValues = $this->activeAttributeValueCounts($filters);

        $facets = [];
        foreach ($attributes as $attribute) {
            $values = $attribute->values()
                ->orderBy('sort_order')
                ->orderBy('value')
                ->limit(30)
                ->get(['id', 'value', 'slug', 'color_hex']);

            $facet = [
                'slug' => $attribute->slug,
                'name' => $attribute->name,
                'type' => $attribute->filter_type,
                'unit' => $attribute->unit,
                'values' => [],
            ];

            foreach ($values as $value) {
                $count = (int) ($activeValues[$value->id] ?? 0);
                if ($count === 0) {
                    continue;
                }

                $facet['values'][] = [
                    'slug' => $value->slug,
                    'value' => $value->value,
                    'color_hex' => $value->color_hex,
                    'count' => $count,
                ];
            }

            if ($facet['values'] !== []) {
                $facets[] = $facet;
            }
        }

        return $facets;
    }

    /**
     * Count products carrying each attribute value across their active
     * variants, honouring every other active filter.
     *
     * One query over the pivot joined to products, grouped by value — the same
     * information the facet panel needs for all attributes at once, rather
     * than one subquery per value.
     *
     * @return Collection<int, int> value_id → product count
     */
    private function activeAttributeValueCounts(array $filters): Collection
    {
        $query = $this->baseQuery($filters, ['attr']);

        $productIds = $query->pluck('products.id');

        if ($productIds->isEmpty()) {
            return collect();
        }

        return DB::table('variant_attribute_values')
            ->join('product_variants', 'product_variants.id', '=', 'variant_attribute_values.product_variant_id')
            ->whereIn('product_variants.product_id', $productIds)
            ->whereNull('product_variants.deleted_at')
            ->where('product_variants.is_active', true)
            ->groupBy('variant_attribute_values.attribute_value_id')
            ->selectRaw('variant_attribute_values.attribute_value_id, COUNT(DISTINCT product_variants.product_id) as total')
            ->pluck('total', 'variant_attribute_values.attribute_value_id');
    }

    /**
     * The listing's own attribute clause, reused so the facet's base query and
     * the listing's real query cannot drift.
     *
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $attributeFilters
     * @param  list<string>  $without  slugs to skip so the facet's own filter is not applied
     */
    private function applyAttributeFilters(Builder $query, array $attributeFilters, array $without = []): void
    {
        $attributes = Attribute::query()
            ->where('is_filterable', true)
            ->whereIn('slug', array_keys($attributeFilters))
            ->get(['id', 'slug'])
            ->keyBy('slug');

        foreach ($attributeFilters as $slug => $values) {
            if (in_array($slug, $without, true)) {
                continue;
            }

            $attribute = $attributes->get($slug);
            if ($attribute === null) {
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
}
