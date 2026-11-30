<?php

namespace App\Services\Cart;

use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Support\ProductPriceResolver;
use Illuminate\Support\Collection;

/**
 * The cart's priced payload — the one code path every cart response takes.
 *
 * `GET /cart` and `POST /cart/quote` both answer the same question: what do
 * these (variant, quantity) pairs cost? The service exists so the answer is
 * computed exactly once — price, discount, stock, the warning a price moved —
 * and a controller that tries to compute its own is a bug.
 *
 * What it does for each line:
 *
 *   - resolves the effective price through ProductPriceResolver, so the card
 *     and the cart and the checkout all see the same number;
 *   - reports `available_quantity` capped at 10 for the exposure rule the
 *     listing already uses — a customer sees "only a few left", never the
 *     real warehouse depth;
 *   - marks `blocking_issues` (unavailable, out_of_stock, quantity_exceeds_stock)
 *     and `warnings` (price_changed) so the UI can show them without deciding
 *     for itself;
 *   - computes the summary's subtotal/discount/total — all integer USD cents.
 *
 * The cart does NOT reserve stock. `available` is the answer to "could this
 * be bought right now", not "is this set aside" — reservation happens at
 * checkout in Phase 9.
 */
final class CartPricingService
{
    public function __construct(
        private readonly ProductPriceResolver $prices,
    ) {}

    /**
     * Build the priced payload for a set of lines.
     *
     * Each line is `{variant, quantity, price_at_add?}` — the variant is the
     * loaded model so the service does not query per line. The shape matches
     * what the cart endpoints return.
     *
     * @param  iterable<int, array{variant: ProductVariant, quantity: int, price_at_add?: int|null}>  $lines
     * @return array{lines: list<array>, summary: array}
     */
    public function build(iterable $lines): array
    {
        $out = [];
        $subtotal = 0;
        $discountTotal = 0;
        $totalQuantity = 0;

        foreach ($lines as $line) {
            $variant = $line['variant'];
            $quantity = (int) $line['quantity'];
            $priceAtAdd = $line['price_at_add'] ?? null;

            if ($variant->product === null || $variant->product_id === null) {
                // A variant that does not resolve to a product is reported as
                // unavailable rather than priced, because a guest quote can
                // name an id that does not exist.
                $out[] = [
                    'variant_id' => $variant->id,
                    'product' => null,
                    'variant' => ['sku' => null, 'attributes' => []],
                    'quantity' => $quantity,
                    'unit_price' => null,
                    'original_unit_price' => null,
                    'discount_percent' => null,
                    'line_total' => null,
                    'in_stock' => false,
                    'available_quantity' => null,
                    'max_quantity' => null,
                    'blocking_issues' => [['code' => 'unavailable']],
                    'warnings' => [],
                ];
                continue;
            }

            $resolved = $this->prices->resolve($variant);
            $unitPrice = $resolved['price_cents'];
            $originalUnitPrice = $resolved['compare_at_cents'];
            $discountPercent = $resolved['discount_percent'];

            $inStock = $this->isInStock($variant);
            $available = $this->availableQuantity($variant);
            $maxQuantity = min($this->maxPerLine(), $available ?? $this->maxPerLine());

            $blocking = $this->blockingIssues($variant, $quantity);
            $warnings = $this->warnings($variant, $priceAtAdd);

            $lineTotal = $unitPrice * $quantity;
            $lineSubtotal = $originalUnitPrice !== null && $originalUnitPrice > $unitPrice
                ? $originalUnitPrice * $quantity
                : $lineTotal;
            $lineDiscount = $lineSubtotal - $lineTotal;

            $out[] = [
                'variant_id' => $variant->id,
                'product' => $this->productPayload($variant),
                'variant' => $this->variantPayload($variant),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'original_unit_price' => $originalUnitPrice,
                'discount_percent' => $discountPercent,
                'line_subtotal' => $lineSubtotal,
                'line_discount' => $lineDiscount,
                'line_total' => $lineTotal,
                'in_stock' => $inStock,
                'available_quantity' => $available,
                'max_quantity' => $maxQuantity,
                'blocking_issues' => $blocking,
                'warnings' => $warnings,
            ];

            $subtotal += $lineSubtotal;
            $discountTotal += $lineDiscount;
            $totalQuantity += $quantity;
        }

        return [
            'lines' => $out,
            'summary' => [
                'lines_count' => count($out),
                'total_quantity' => $totalQuantity,
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'total' => $subtotal - $discountTotal,
                'has_blocking_issues' => collect($out)->contains(fn (array $l): bool => $l['blocking_issues'] !== []),
            ],
        ];
    }

    /**
     * Whether a variant is sellable right now.
     *
     * Active, priced, and the product it hangs on is published and not deleted.
     * A variant that fails any of these is a blocking issue, not a hidden line.
     */
    private function isInStock(ProductVariant $variant): bool
    {
        $product = $variant->product;
        return $variant->is_active
            && $product->status->value === 'active'
            && $product->deleted_at === null
            && $variant->price_cents !== null;
    }

    /**
     * The available count a customer may see, capped at the exposure ceiling.
     *
     * `stock` is the available quantity the variant has — the seeded default
     * until the order pipeline lands — capped at 10 so the API answers "how
     * many can I add" with a small number that signals scarcity without
     * telling the world how much the warehouse actually holds.
     */
    private function availableQuantity(ProductVariant $variant): ?int
    {
        if (! $this->isInStock($variant)) {
            return 0;
        }

        return min($variant->stock ?? 0, 10);
    }

    /**
     * The cart's own quantity ceiling.
     */
    private function maxPerLine(): int
    {
        return (int) config('shop.cart.max_quantity_per_line', 10);
    }

    /**
     * The blocking issues for a line — the reasons it cannot be bought.
     *
     * @return list<array{code: string}>
     */
    private function blockingIssues(ProductVariant $variant, int $quantity): array
    {
        $product = $variant->product;
        $issues = [];

        if (! $variant->is_active || $product->status->value !== 'active' || $product->deleted_at !== null) {
            $issues[] = ['code' => 'unavailable'];
            return $issues;
        }

        $available = $this->availableQuantity($variant);
        if ($available === 0) {
            $issues[] = ['code' => 'out_of_stock'];
        } elseif ($available !== null && $quantity > $available) {
            $issues[] = ['code' => 'quantity_exceeds_stock', 'available' => $available];
        }

        return $issues;
    }

    /**
     * The warnings for a line — changes since it was added.
     *
     * @return list<array{code: string, from?: int, to?: int}>
     */
    private function warnings(ProductVariant $variant, ?int $priceAtAdd): array
    {
        if ($priceAtAdd === null) {
            return [];
        }

        $current = (int) $variant->price_cents;
        if ($current === $priceAtAdd) {
            return [];
        }

        return [['code' => 'price_changed', 'from' => $priceAtAdd, 'to' => $current]];
    }

    /**
     * The product block a line shows.
     */
    private function productPayload(ProductVariant $variant): array
    {
        $product = $variant->product;
        $image = $product->primaryImage;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'image' => $image ? ['url' => $image->publicUrl(), 'alt' => $image->alt_text] : null,
            'brand' => $product->brand?->name,
        ];
    }

    /**
     * The variant block a line shows.
     */
    private function variantPayload(ProductVariant $variant): array
    {
        return [
            'sku' => $variant->sku,
            'attributes' => $variant->attributeValues
                ->map(fn ($value): array => [
                    'name' => $value->attribute?->name,
                    'value' => $value->value,
                ])
                ->values()
                ->all(),
        ];
    }
}
