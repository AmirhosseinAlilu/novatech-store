<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductVariant;

/**
 * The one place a price is computed.
 *
 * ADR-004 makes the variant the sellable unit, so there is no "the product's
 * price" — there is the cheapest active variant's price, and the whole
 * storefront (listing card, detail page, Phase 9 checkout) has to mean the same
 * thing by it. That calculation lives here exactly once; a controller that
 * invents its own is a bug.
 *
 * What a "price" is for Phase 5:
 *
 *   - the candidate set is the product's *active* variants;
 *   - when inventory exists it further narrows to variants with stock —
 *     until then, active is treated as sellable;
 *   - `price` is that variant's price_cents; `compare_at` its
 *     compare_price_cents when it is genuinely higher (a compare price below
 *     the sell price is not a discount, it is a data error);
 *   - `discount_percent` is integer-rounded percentage off compare_at —
 *     (compare_at - price) / compare_at * 100 — or null when there is none.
 *
 * Everything is integer USD cents. No float ever enters or leaves this class.
 */
final class ProductPriceResolver
{
    /**
     * The price the storefront should advertise for one variant.
     *
     * @return array{price_cents: int, compare_at_cents: int|null, discount_percent: int|null}
     */
    public function resolve(ProductVariant $variant): array
    {
        $price = (int) $variant->price_cents;
        $compare = $variant->compare_price_cents;

        if ($compare !== null && $compare <= $price) {
            $compare = null;
        }

        return [
            'price_cents' => $price,
            'compare_at_cents' => $compare,
            'discount_percent' => $compare === null
                ? null
                : (int) round(($compare - $price) / $compare * 100),
        ];
    }

    /**
     * The range a listing card or the facets panel shows for a product.
     *
     * min/max are over the active variants — the "prefer in-stock" narrowing is
     * applied inside ProductAggregateService when it writes the denormalised
     * columns, and callers that loaded variants can get the live answer here.
     *
     * @return array{min_cents: int|null, max_cents: int|null, compare_at_min_cents: int|null, max_discount_percent: int|null}
     */
    public function rangeFor(Product $product): array
    {
        $variants = $product->variants->where('is_active', true);

        if ($variants->isEmpty()) {
            return [
                'min_cents' => null,
                'max_cents' => null,
                'compare_at_min_cents' => null,
                'max_discount_percent' => null,
            ];
        }

        $prices = $variants->pluck('price_cents')->map(fn (mixed $p): int => (int) $p);
        $compares = $variants->pluck('compare_price_cents')
            ->filter(fn (mixed $c): bool => $c !== null)
            ->map(fn (mixed $c): int => (int) $c);

        $bestDiscount = $variants
            ->map(fn (ProductVariant $v): ?int => $this->resolve($v)['discount_percent'])
            ->filter()
            ->max();

        return [
            'min_cents' => (int) $prices->min(),
            'max_cents' => (int) $prices->max(),
            'compare_at_min_cents' => $compares->isEmpty() ? null : (int) $compares->min(),
            'max_discount_percent' => $bestDiscount === null ? null : (int) $bestDiscount,
        ];
    }
}
