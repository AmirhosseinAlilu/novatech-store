<?php

namespace App\Http\Controllers\Api\V1\Cart;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DELETE /api/v1/cart
 *
 * Empty the caller's cart. The cart itself stays — a user with an empty
 * cart is a user, not a missing cart — so the response is the empty payload
 * rather than a deleted record.
 */
final class ClearCartController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $cart = $request->user()->cart()->first();

        if ($cart !== null) {
            $cart->items()->delete();
            $cart->touchActivity();
        }

        return ApiResponse::success(null, [], 204);
    }
}
