<?php

namespace App\Services\Catalog;

use App\Contracts\ProductSearchEngine;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A LIKE-based search backend for catalogues too small to need a real index.
 *
 * The whole point of the ProductSearchEngine interface is that this class is a
 * stopgap: it answers "which published products match these words" with plain
 * SQL and no external service, and a smarter engine replaces it by
 * implementing the same contract and rebinding the interface.
 *
 * What a match means here:
 *
 *   - every word of the normalized term must appear *somewhere* — the product's
 *     name, a variant SKU, the brand name, a category name, or a descriptive
 *     attribute value. "Samsung 128GB" matches a product whose name is
 *     "Samsung" and whose storage value is "128GB", because each word matched
 *     something.
 *   - all comparison is done after TextNormalizer has folded both the
 *     term and — via the LIKE patterns — the columns it is compared against.
 *     The normaliser folds case, Unicode digits, and variant letterforms so
 *     LIKE matches consistently across input variations.
 *   - LIKE is prefix-free on the indexed side only; %…% still cannot use an
 *     index, which is the documented ceiling of this engine. Fine at catalogue
 *     scale in this phase; the interface exists for the phase that needs more.
 *
 * Relevance is a score, not a flag: exact SKU beats name-prefix beats
 * name-contains beats brand/category beats attribute value. The caller orders
 * by it when the client asked for `relevance`.
 */
final class DatabaseProductSearchEngine implements ProductSearchEngine
{
    /**
     * @return list<int>
     */
    public function search(string $term, int $limit = 1000): array
    {
        $words = TextNormalizer::words(TextNormalizer::normalise($term));

        if ($words === []) {
            return [];
        }

        return $this->baseQuery()
            ->where(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $query->where(function (Builder $wordQuery) use ($word): void {
                        $this->matchWord($wordQuery, $word);
                    });
                }
            })
            ->limit($limit)
            ->pluck('id')
            ->all();
    }

    /**
     * @return list<int>
     */
    public function suggestProducts(string $term, int $limit = 5): array
    {
        $normalised = TextNormalizer::normalise($term);
        $like = '%'.TextNormalizer::escapeLike($normalised).'%';

        return $this->baseQuery()
            ->where(function (Builder $query) use ($like): void {
                $query->where('products.name', 'like', $like)
                    ->orWhereHas('variants', fn (Builder $v) => $v->where('product_variants.sku', 'like', $like));
            })
            ->orderByRaw(
                'CASE WHEN products.name LIKE ? THEN 0 WHEN products.name LIKE ? THEN 1 ELSE 2 END',
                [TextNormalizer::escapeLike($normalised).'%', '%'.TextNormalizer::escapeLike($normalised).'%'],
            )
            ->limit($limit)
            ->pluck('id')
            ->all();
    }

    /**
     * @return Collection<int, array{kind: 'brand'|'category', id: int, name: string, slug: string}>
     */
    public function suggestTaxonomy(string $term, int $limit = 6): Collection
    {
        $normalised = TextNormalizer::normalise($term);
        $like = '%'.TextNormalizer::escapeLike($normalised).'%';
        $each = intdiv($limit, 2);

        $brands = Brand::query()
            ->active()
            ->where('name', 'like', $like)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit($each)
            ->get(['id', 'name', 'slug'])
            ->map(fn (Brand $b): array => [
                'kind' => 'brand',
                'id' => $b->id,
                'name' => $b->name,
                'slug' => $b->slug,
            ]);

        $categories = Category::query()
            ->active()
            ->where('name', 'like', $like)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit($limit - $brands->count())
            ->get(['id', 'name', 'slug'])
            ->map(fn (Category $c): array => [
                'kind' => 'category',
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
            ]);

        return $brands->concat($categories)->values();
    }

    public function supportsRelevance(string $term): bool
    {
        return TextNormalizer::normalise($term) !== '';
    }

    /**
     * The relevance ORDER BY the listing prepends when `sort=relevance`.
     *
     * Returns [sql, bindings] so the caller can orderByRaw() it. Every value is
     * a bound parameter — the score is a ranking signal, not a place for string
     * interpolation.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    public function relevanceOrderBy(string $term): array
    {
        $normalised = TextNormalizer::normalise($term);
        $exact = TextNormalizer::escapeLike($normalised);
        $prefix = $exact.'%';
        $contains = '%'.$exact.'%';

        // Exact SKU match outranks everything — typing the code on the box must
        // land on its product first, ahead of anything that merely shares the
        // letters.
        $sql = <<<'SQL'
CASE
    WHEN EXISTS (
        SELECT 1 FROM product_variants
        WHERE product_variants.product_id = products.id
          AND product_variants.deleted_at IS NULL
          AND product_variants.sku = ?
    ) THEN 0
    WHEN products.name LIKE ? THEN 1
    WHEN products.name LIKE ? THEN 2
    WHEN EXISTS (
        SELECT 1 FROM brands
        WHERE brands.id = products.brand_id
          AND brands.deleted_at IS NULL
          AND brands.name LIKE ?
    ) THEN 3
    WHEN EXISTS (
        SELECT 1 FROM category_product
        JOIN categories ON categories.id = category_product.category_id
        WHERE category_product.product_id = products.id
          AND categories.deleted_at IS NULL
          AND categories.name LIKE ?
    ) THEN 4
    WHEN EXISTS (
        SELECT 1 FROM product_variants
        WHERE product_variants.product_id = products.id
          AND product_variants.deleted_at IS NULL
          AND product_variants.sku LIKE ?
    ) THEN 5
    ELSE 6
END
SQL;

        return [$sql, [$exact, $prefix, $contains, $contains, $contains, $contains]];
    }

    /**
     * One word against the product's searchable surface.
     *
     * OR across every field; the caller ANDs across words. The LIKE pattern is
     * bound — the word is never concatenated into SQL.
     */
    private function matchWord(Builder $query, string $word): void
    {
        $like = '%'.TextNormalizer::escapeLike($word).'%';

        $query->where('products.name', 'like', $like)
            ->orWhere('products.short_description', 'like', $like)
            ->orWhereHas('variants', fn (Builder $v) => $v->where('product_variants.sku', 'like', $like))
            ->orWhereHas('brand', fn (Builder $b) => $b->where('brands.name', 'like', $like))
            ->orWhereHas('categories', fn (Builder $c) => $c->where('categories.name', 'like', $like))
            ->orWhereHas('descriptiveValues', fn (Builder $d) => $d->where('attribute_values.value', 'like', $like));
    }

    /**
     * The published-only base every public query starts from.
     *
     * @return Builder<Product>
     */
    private function baseQuery(): Builder
    {
        return Product::query()->published()->select('products.id');
    }
}
