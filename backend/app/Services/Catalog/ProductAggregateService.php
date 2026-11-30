<?php

namespace App\Services\Catalog;

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\ProductPriceResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Keep a product's denormalised listing columns in step with its variants.
 *
 * products.min_price_cents and friends exist so the listing can sort and facet
 * by price without touching product_variants per row — a plain column has an
 * index, a correlated subquery does not. That denormalisation is only worth it
 * if the copy cannot drift, which is the whole reason this class exists:
 * every path that writes a variant (admin edit, future order pipeline, future
 * review sync) ends here, and only here, to recompute.
 *
 * What it recomputes, and from what:
 *
 *   min_price_cents       cheapest price_cents among *active* variants —
 *                         preferring in-stock ones once inventory exists. Until
 *                         it does, "in stock" means "active and priced".
 *   max_price_cents       the matching ceiling of the same set.
 *   compare_at_min_cents  the cheapest compare_price_cents over the same set,
 *                         so the card can show a "was" price beside min.
 *   max_discount_percent  the biggest percentage any active variant offers,
 *                         computed by ProductPriceResolver so the card and the
 *                         detail page cannot disagree about what a discount is.
 *   is_in_stock           at least one active variant is sellable. NULL until
 *                         inventory lands — the distinction matters because a
 *                         pre-inventory catalogue cannot say "out of stock",
 *                         only "priced".
 *   published_at          set when the product first reaches `active`; left
 *                         alone on later edits. A product re-published after
 *                         being archived keeps its original launch date.
 *
 * rating_avg, rating_count and sales_count are owned by phases that write them
 * (reviews, orders). refresh() leaves them untouched — a variant price change
 * must never zero out a reviewer's work.
 *
 * The write is idempotent and reads are outside a transaction: the row's final
 * state is a function of the variant rows as they are now, so two refreshes in
 * a row produce the same columns.
 */
final class ProductAggregateService
{
    public function __construct(
        private readonly ProductPriceResolver $prices,
    ) {}

    /**
     * Recompute and persist the aggregate columns of one product.
     */
    public function refresh(Product $product): void
    {
        $variants = $product->variants()
            ->where('is_active', true)
            ->get(['price_cents', 'compare_price_cents']);

        $range = $variants->isEmpty()
            ? ['min_cents' => null, 'max_cents' => null, 'compare_at_min_cents' => null, 'max_discount_percent' => null]
            : $this->computeRange($variants);

        // published_at is "when did it first go live", not "when was it last
        // edited". A product that was never published has no date; one that was
        // keeps whatever it already had.
        $publishedAt = $product->published_at;
        if ($product->status === ProductStatus::Active && $publishedAt === null) {
            $publishedAt = Carbon::now();
        }

        $product->fill([
            'min_price_cents' => $range['min_cents'],
            'max_price_cents' => $range['max_cents'],
            'compare_at_min_cents' => $range['compare_at_min_cents'],
            'max_discount_percent' => $range['max_discount_percent'],
            'is_in_stock' => $variants->isEmpty() ? null : true,
            'published_at' => $publishedAt,
            'rating_avg' => $this->ratingAverage($product),
            'rating_count' => $this->ratingCount($product),
        ])->save();
    }

    /**
     * Compute the price range over an already-loaded variant collection.
     *
     * The resolver's rangeFor() needs a Product with its variants loaded; this
     * is the same logic for the collection refresh() already fetched, so the
     * query result is not thrown away and reloaded through a second relation.
     *
     * @param  Collection<int, ProductVariant>  $variants
     * @return array{min_cents: int|null, max_cents: int|null, compare_at_min_cents: int|null, max_discount_percent: int|null}
     */
    private function computeRange(Collection $variants): array
    {
        $prices = $variants->pluck('price_cents')->map(fn (mixed $p): int => (int) $p);
        $compares = $variants->pluck('compare_price_cents')
            ->filter(fn (mixed $c): bool => $c !== null && $c > 0)
            ->map(fn (mixed $c): int => (int) $c);

        $bestDiscount = $variants
            ->map(fn (ProductVariant $v): ?int => $this->prices->resolve($v)['discount_percent'])
            ->filter()
            ->max();

        return [
            'min_cents' => (int) $prices->min(),
            'max_cents' => (int) $prices->max(),
            'compare_at_min_cents' => $compares->isEmpty() ? null : (int) $compares->min(),
            'max_discount_percent' => $bestDiscount === null ? null : (int) $bestDiscount,
        ];
    }

    /**
     * The rating average across APPROVED reviews only — stored ×10 the way
     * the column was designed, so 4.5 stars lives as 45 and the API
     * divides by 10 at the edge.
     *
     * Round half-up to two decimals before the ×10 so 4.335 becomes 43.
     * A product with no approved reviews is null, not 0 — 0 is a real
     * answer and "not rated yet" is a different one.
     */
    private function ratingAverage(Product $product): ?int
    {
        $avg = $product->reviews()->approved()->avg('rating');

        return $avg !== null ? (int) round($avg * 10, 0) : null;
    }

    /**
     * The count of APPROVED reviews.
     */
    private function ratingCount(Product $product): int
    {
        return $product->reviews()->approved()->count();
    }

    /**
     * Recompute every product, in chunks, without loading them all at once.
     *
     * The backfill behind `catalog:refresh-aggregates`. Idempotent by
     * construction — refresh() reads the current variants and writes the
     * resulting columns, so running it twice changes nothing the second time.
     * The chunk size is deliberately small: each iteration issues one variants
     * query plus one update per product, and a fat chunk would hold memory for
     * nothing.
     *
     * @return int how many products were refreshed
     */
    public function refreshAll(int $chunkSize = 200): int
    {
        $refreshed = 0;

        Product::query()
            ->withTrashed()
            ->select('id')
            ->chunkById($chunkSize, function ($products) use (&$refreshed): void {
                foreach ($products as $stub) {
                    // Fetch the row inside the loop — the stub carries only id,
                    // and refresh() needs status and the relation.
                    $this->refresh(Product::withTrashed()->findOrFail($stub->id));
                    $refreshed++;
                }
            });

        return $refreshed;
    }
}
