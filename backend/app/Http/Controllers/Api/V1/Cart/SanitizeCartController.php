<?php

namespace App\Http\Controllers\Api\V1\Cart;

use App\Actions\Cart\SanitizeCart;
use App\Http\Controllers\Controller;
use App\Services\Cart\CartPricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/cart/sanitize
 *
 * Fix the cart — clamp over-stock quantities, drop unavailable lines. The
 * cart it returns is the same shape as `GET /cart`, plus a `meta` report of
 * what the fix actually did so the UI can say what changed rather than just
 * "your cart is different now".
 */
final class SanitizeCartController extends Controller
{
    public function __invoke(Request $request, SanitizeCart $sanitize, CartPricingService $pricing): JsonResponse
    {
        $cart = $request->user()->cart()->first();

        if ($cart === null) {
            return ApiResponse::success([
                'lines' => [],
                'summary' => [
                    'lines_count' => 0,
                    'total_quantity' => 0,
                    'subtotal' => 0,
                    'discount_total' => 0,
                    'total' => 0,
                    'has_blocking_issues' => false,
                ],
            ]);
        }

        $report = $sanitize->execute($cart);

        $lines = collect($report['lines'])->map(fn ($item): array => [
            'variant' => $item->variant->load('product.brand', 'product.primaryImage', 'attributeValues.attribute'),
            'quantity' => $item->quantity,
            'price_at_add' => $item->price_at_add,
        ]);

        return ApiResponse::success($pricing->build($lines), [
            'sanitized' => [
                'removed' => $report['removed'],
                'clamped' => $report['clamped'],
            ],
        ]);
    }
}
