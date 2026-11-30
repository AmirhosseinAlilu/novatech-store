<?php

namespace App\Services\Checkout;

use App\Models\Coupon;
use App\Models\ProductVariant;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Cart\CartPricingService;
use App\Services\Coupons\CouponService;
use App\Support\Money\Allocator;
use App\Support\ProductPriceResolver;
use Illuminate\Support\Collection;

/**
 * The one place checkout math happens.
 *
 * `POST /checkout/summary` and `PlaceOrderAction` both call this — a caller
 * that computes its own total is a bug, because two answers to "what does
 * this order cost" is how a customer ends up charged a different number
 * than they saw.
 *
 * The pipeline, in order:
 *
 *   1. lines — effective unit prices via the shared pricing resolver, same
 *      as the cart and the card;
 *   2. product_discount_total — the catalogue's own (compare-at vs price);
 *   3. coupon — validated by CouponService and allocated across eligible
 *      lines by `Allocator`;
 *   4. shipping — the chosen method's cost via ShippingCalculator;
 *   5. tax — `tax.rate_percent` of the discounted lines (not shipping),
 *      allocated back across lines by `Allocator`;
 *   6. grand_total — the invariant
 *      `subtotal − product_discount − coupon_discount + shipping + tax`.
 *
 * Everything is integer USD cents. Nothing is a float, ever.
 */
final class OrderPricingService
{
    public function __construct(
        private readonly CartPricingService $cartPricing,
        private readonly ProductPriceResolver $prices,
        private readonly CouponService $coupons,
    ) {}

    /**
     * Build the priced checkout for a set of cart lines plus the delivery
     * choices.
     *
     * @param  iterable<int, array{variant: ProductVariant, quantity: int}>  $cartLines
     * @return array{
     *     lines: list<array>,
     *     subtotal: int,
     *     product_discount_total: int,
     *     coupon_code: string|null,
     *     coupon_discount_total: int,
     *     coupon_error: string|null,
     *     coupon_usage_id: int|null,
     *     shipping_method: ShippingMethod|null,
     *     shipping_total: int,
     *     tax_total: int,
     *     grand_total: int,
     *     shipping_options: list<array>,
     * }
     */
    public function build(
        iterable $cartLines,
        ?ShippingMethod $shippingMethod,
        ?Coupon $coupon,
        ?User $user,
        ?int $addressProvinceId = null,
        ?int $couponUsageId = null,
    ): array {
        $cartPayload = $this->cartPricing->build($cartLines);
        $lines = $cartPayload['lines'];
        $subtotal = $cartPayload['summary']['subtotal'];
        $productDiscount = $cartPayload['summary']['discount_total'];
        $effectiveSubtotal = $subtotal - $productDiscount;

        // Coupon — validated against the effective subtotal, allocated to
        // the eligible lines.
        $couponResult = $this->coupons->evaluate($coupon, $lines, $effectiveSubtotal, $user);
        $couponDiscount = $couponResult['discount_total'];
        $couponError = $couponResult['error'];
        $couponPerLine = $couponResult['per_line'];

        // Shipping — cost for this method over the discounted lines.
        $shippingTotal = $shippingMethod?->costFor($effectiveSubtotal - $couponDiscount) ?? 0;

        // Tax — rate × discounted lines (not shipping). Allocated back to
        // lines so the order items carry the same answer.
        $taxTotal = $this->taxTotal($effectiveSubtotal - $couponDiscount);
        $taxPerLine = Allocator::allocate(
            $taxTotal,
            array_map(fn (array $l): int => (int) ($l['line_total'] ?? 0), $lines),
        );

        $grandTotal = $effectiveSubtotal - $couponDiscount + $shippingTotal + $taxTotal;

        // Attach per-line allocation so the order items can be written with
        // the same answers the summary showed.
        foreach ($lines as $i => $line) {
            $lines[$i]['coupon_discount'] = $couponPerLine[$i] ?? 0;
            $lines[$i]['tax_amount'] = $taxPerLine[$i] ?? 0;
        }

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'product_discount_total' => $productDiscount,
            'coupon_code' => $coupon?->code,
            'coupon_discount_total' => $couponDiscount,
            'coupon_error' => $couponError,
            'coupon_usage_id' => $couponUsageId,
            'shipping_method' => $shippingMethod,
            'shipping_total' => $shippingTotal,
            'tax_total' => $taxTotal,
            'grand_total' => $grandTotal,
            'shipping_options' => $this->shippingOptions($effectiveSubtotal - $couponDiscount, $addressProvinceId),
        ];
    }

    /**
     * What tax the order should carry.
     *
     * `tax.rate_percent` = 0 means disabled — the whole computation is a no-op
     * rather than producing zero rows.
     */
    private function taxTotal(int $discountedSubtotal): int
    {
        $rate = (int) config('shop.tax.rate_percent', 0);

        if ($rate <= 0 || $discountedSubtotal <= 0) {
            return 0;
        }

        return (int) round($discountedSubtotal * $rate / 100);
    }

    /**
     * Which shipping methods this province can use, with costs.
     *
     * @return list<array>
     */
    private function shippingOptions(int $discountedSubtotal, ?int $provinceId): array
    {
        $methods = ShippingMethod::query()
            ->active()
            ->with('provinces')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return $methods->map(function (ShippingMethod $method) use ($discountedSubtotal, $provinceId): array {
            $available = $provinceId === null || $method->availableFor($provinceId);

            return [
                'code' => $method->code,
                'name' => $method->name,
                'description' => $method->description,
                'cost' => $available ? $method->costFor($discountedSubtotal) : null,
                'free_over' => $method->free_over,
                'estimated_days_min' => $method->estimated_days_min,
                'estimated_days_max' => $method->estimated_days_max,
                'available' => $available,
            ];
        })->values()->all();
    }
}
