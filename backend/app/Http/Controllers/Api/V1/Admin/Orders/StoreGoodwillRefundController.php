<?php

namespace App\Http\Controllers\Api\V1\Admin\Orders;

use App\Enums\PaymentStatus;
use App\Enums\RefundType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Refunds\StoreGoodwillRefundRequest;
use App\Http\Resources\Returns\RefundResource;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Services\Returns\RefundExecutor;
use App\Services\Returns\RefundLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class StoreGoodwillRefundController extends Controller
{
    public function __invoke(
        StoreGoodwillRefundRequest $request,
        Order $order,
        RefundLedger $ledger,
        RefundExecutor $executor
    ): JsonResponse {
        $user = $request->user();

        $payment = Payment::where('order_id', $order->id)
            ->where('status', PaymentStatus::Successful)
            ->latest()
            ->first();

        if (! $payment) {
            throw ValidationException::withMessages([
                'payment' => ['No successful payment was found for this order.'],
            ]);
        }

        $amount = (int) $request->input('amount');
        $reason = (string) $request->input('reason');
        $note = $request->input('note') ? "{$reason} | {$request->input('note')}" : $reason;
        $isManual = (bool) $request->boolean('is_manual');

        $refund = $ledger->reserve(
            order: $order,
            payment: $payment,
            amount: $amount,
            type: RefundType::Goodwill,
            reasonCode: 'goodwill',
            note: $note,
            requestedBy: $user->id,
            isManual: $isManual,
        );

        if (! $isManual) {
            $executor->execute($refund, $user);
        }

        return (new RefundResource($refund->fresh()))
            ->response()
            ->setStatusCode(201);
    }
}
