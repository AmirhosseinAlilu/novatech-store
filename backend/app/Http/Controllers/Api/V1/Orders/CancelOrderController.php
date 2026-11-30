<?php

namespace App\Http\Controllers\Api\V1\Orders;

use App\Actions\Checkout\CancelOrderAction;
use App\Http\Controllers\Controller;
use App\Models\Orders\Order;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class CancelOrderController extends Controller
{
    public function __invoke(Request $request, string $number, CancelOrderAction $cancel): JsonResponse
    {
        $order = Order::query()->where('number', $number)->firstOrFail();

        if ($order->user_id !== $request->user()->id) {
            abort(404);
        }

        try {
            $cancel->execute($order);
        } catch (ValidationException $e) {
            return ApiResponse::error('cannot_cancel', $e->getMessage(), 422);
        }

        return ApiResponse::success(null, [], 204);
    }
}
