<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Models\Orders\Payment;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/payments/mock/{authority}
 *
 * The mock gateway's data — what the SPA's test page needs to show the
 * customer before they click success/fail/cancel. 404 when the mock is off
 * (or in production without demo mode).
 */
final class MockPaymentController extends Controller
{
    public function __invoke(string $authority): JsonResponse
    {
        if (! (bool) config('shop.payment.gateways.mock.enabled') || (app()->environment('production') && ! (bool) config('shop.demo_mode'))) {
            abort(404);
        }

        $payment = Payment::query()
            ->where('gateway_reference', $authority)
            ->with('order')
            ->firstOrFail();

        return ApiResponse::success([
            'amount' => $payment->amount,
            'order_number' => $payment->order->number,
            'reference' => $payment->reference,
        ]);
    }
}
