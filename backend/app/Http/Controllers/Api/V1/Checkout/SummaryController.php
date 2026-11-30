<?php

namespace App\Http\Controllers\Api\V1\Checkout;

use App\Http\Controllers\Controller;
use App\Http\Requests\Checkout\SummaryRequest;
use App\Models\Address;
use App\Models\Coupon;
use App\Models\ShippingMethod;
use App\Services\Checkout\OrderPricingService;
use App\Services\Coupons\CouponService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/checkout/summary
 *
 * The priced preview — the numbers the customer sees before committing.
 * Stateless by design: a summary is a read, not a write, so asking for a
 * price must never create an order or a coupon usage.
 */
final class SummaryController extends Controller
{
    public function __invoke(
        SummaryRequest $request,
        OrderPricingService $pricing,
        CouponService $coupons,
    ): JsonResponse {
        $user = $request->user();
        $validated = $request->validated();

        $cart = $user->cart()->first();

        if ($cart === null || $cart->items()->count() === 0) {
            return ApiResponse::error('cart_empty', 'Your cart is empty.', 422);
        }

        $cartLines = $cart->items()
            ->with('variant.product.brand', 'variant.product.primaryImage', 'variant.attributeValues.attribute')
            ->get()
            ->map(fn ($item): array => [
                'variant' => $item->variant,
                'quantity' => $item->quantity,
                'price_at_add' => $item->price_at_add,
            ]);

        $address = null;
        if (! empty($validated['address_id'])) {
            $address = Address::query()->where('user_id', $user->id)->find($validated['address_id']);
            if ($address === null) {
                return ApiResponse::error('address_not_found', 'Address not found.', 422);
            }
        }

        $shippingMethod = null;
        if (! empty($validated['shipping_method_code'])) {
            $shippingMethod = ShippingMethod::query()
                ->active()
                ->where('code', $validated['shipping_method_code'])
                ->first();
        }

        $coupon = null;
        $couponError = null;
        if (! empty($validated['coupon_code'])) {
            $coupon = $coupons->find($validated['coupon_code']);
            if ($coupon === null) {
                $couponError = 'coupon_not_found';
            }
        }

        $result = $pricing->build(
            $cartLines,
            $shippingMethod,
            $coupon,
            $user,
            $address?->province_id,
        );

        $hasBlockingIssues = collect($cartLines)->contains(fn (array $l): bool => ! $l['variant']->is_active
            || $l['variant']->availableStock() < $l['quantity']
            || $l['variant']->product->status->value !== 'active');

        return ApiResponse::success([
            'lines' => $result['lines'],
            'subtotal' => $result['subtotal'],
            'product_discount_total' => $result['product_discount_total'],
            'coupon_code' => $result['coupon_code'],
            'coupon_discount_total' => $result['coupon_discount_total'],
            'coupon_error' => $couponError ?? $result['coupon_error'],
            'shipping_total' => $result['shipping_total'],
            'tax_total' => $result['tax_total'],
            'grand_total' => $result['grand_total'],
            'shipping_options' => $result['shipping_options'],
            'has_blocking_issues' => $hasBlockingIssues,
            'open_orders_count' => $user->orders()
                ->whereIn('status', ['pending', 'awaiting_payment'])
                ->count(),
        ]);
    }
}
