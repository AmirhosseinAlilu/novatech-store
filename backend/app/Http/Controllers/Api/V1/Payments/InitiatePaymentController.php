<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Actions\Payments\InitiatePaymentAction;
use App\Http\Controllers\Controller;
use App\Models\Orders\Order;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/v1/orders/{number}/pay
 */
final class InitiatePaymentController extends Controller
{
    public function __invoke(Request $request, string $number, InitiatePaymentAction $initiate): JsonResponse
    {
        $order = Order::query()->where('number', $number)->firstOrFail();

        if ($order->user_id !== $request->user()->id) {
            abort(404);
        }

        $gateway = $request->input('gateway');

        try {
            $result = $initiate->execute($order, $gateway);
        } catch (ValidationException $e) {
            return ApiResponse::error('cannot_pay', $e->getMessage(), 422);
        }

        return ApiResponse::success([
            'payment' => [
                'id' => $result['payment']->id,
                'reference' => $result['payment']->reference,
                'amount' => $result['payment']->amount,
            ],
            'redirect' => $result['redirect'],
        ]);
    }
}
