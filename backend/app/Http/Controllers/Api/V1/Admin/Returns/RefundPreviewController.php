<?php

namespace App\Http\Controllers\Api\V1\Admin\Returns;

use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Returns\RefundPreviewRequest;
use App\Models\Orders\Payment;
use App\Models\Returns\ReturnItem;
use App\Models\Returns\ReturnRequest;
use App\Services\Returns\DTOs\ReturnLineInput;
use App\Services\Returns\RefundCalculator;
use Illuminate\Http\JsonResponse;

final class RefundPreviewController extends Controller
{
    public function __invoke(
        RefundPreviewRequest $request,
        ReturnRequest $returnRequest,
        RefundCalculator $calculator
    ): JsonResponse {
        $order = $returnRequest->order()->with('items')->firstOrFail();
        $payment = Payment::where('order_id', $order->id)
            ->where('status', '!=', 'failed')
            ->latest()
            ->firstOrFail();

        $returnRequest->loadMissing(['items.orderItem']);
        $itemsMap = $returnRequest->items->keyBy('id');

        $inputItems = $request->input('items', []);
        $lineInputs = [];

        foreach ($inputItems as $itemInput) {
            $returnItem = $itemsMap->get($itemInput['return_item_id']);
            if (! $returnItem) {
                continue;
            }

            $orderItem = $returnItem->orderItem;
            if (! $orderItem) {
                continue;
            }

            // Calculate prior returned quantity and prior refunded amount from OTHER return requests
            $priors = ReturnItem::where('order_item_id', $orderItem->id)
                ->where('id', '!=', $returnItem->id)
                ->whereHas('returnRequest', function ($q) {
                    $q->whereIn('status', [
                        ReturnStatus::RefundPending,
                        ReturnStatus::Completed,
                    ]);
                })
                ->get();

            $priorQty = (int) $priors->sum('quantity_accepted');
            $priorAmount = (int) $priors->sum('net_amount');

            $lineInputs[] = new ReturnLineInput(
                orderItemId: $orderItem->id,
                orderedQuantity: (int) $orderItem->quantity,
                lineTotal: (int) $orderItem->line_total,
                previouslyRefundedQuantity: $priorQty,
                previouslyRefundedGross: $priorAmount,
                acceptingQuantity: (int) $itemInput['quantity_accepted'],
                deductionAmount: (int) ($itemInput['deduction_amount'] ?? 0),
                isSellerFault: $returnItem->reason_code?->isSellerFault() ?? false,
            );
        }

        $orderTotalItemsCount = (int) $order->items->sum('quantity');

        // Total accepted in other return requests
        $priorAcceptedOtherReturns = (int) ReturnItem::whereHas('returnRequest', function ($q) use ($order, $returnRequest) {
            $q->where('order_id', $order->id)
                ->where('id', '!=', $returnRequest->id)
                ->whereIn('status', [
                    ReturnStatus::RefundPending,
                    ReturnStatus::Completed,
                ]);
        })->sum('quantity_accepted');

        $currentAcceptedTotal = (int) collect($inputItems)->sum('quantity_accepted');
        $allLinesCompleted = ($priorAcceptedOtherReturns + $currentAcceptedTotal) >= $orderTotalItemsCount;

        $overrideShipping = $request->has('refund_shipping')
            ? $request->boolean('refund_shipping')
            : null;

        $shippingAlreadyRefunded = ReturnRequest::where('order_id', $order->id)
            ->where('id', '!=', $returnRequest->id)
            ->where('refund_shipping', true)
            ->whereIn('status', [ReturnStatus::RefundPending, ReturnStatus::Completed])
            ->exists();

        $committedRefunds = (int) \App\Models\Returns\Refund::where('payment_id', $payment->id)
            ->whereIn('status', [
                \App\Enums\RefundStatus::Pending,
                \App\Enums\RefundStatus::ManualPending,
                \App\Enums\RefundStatus::Succeeded,
            ])
            ->sum('amount');

        $result = $calculator->calculate(
            lines: $lineInputs,
            shippingTotal: (int) $order->shipping_total,
            shippingAlreadyRefunded: $shippingAlreadyRefunded,
            allOrderGoodsCompleted: $allLinesCompleted,
            adminShippingOverride: $overrideShipping,
            paidPaymentAmount: (int) $payment->amount,
            committedRefunds: $committedRefunds,
        );

        return response()->json([
            'data' => [
                'lines_gross_refund' => $result->itemsGrossTotal,
                'lines_deduction_total' => $result->itemsDeductionsTotal,
                'lines_net_refund' => $result->itemsNetTotal,
                'shipping_refund' => $result->shippingRefund,
                'total_refund' => $result->totalRefund,
                'remaining_refundable' => $result->remainingRefundable,
                'exceeds_remaining' => $result->exceedsRemaining,
                'lines' => array_map(fn ($l) => [
                    'order_item_id' => $l->orderItemId,
                    'gross_refund' => $l->grossAmount,
                    'deduction_amount' => $l->deductionAmount,
                    'net_refund' => $l->netAmount,
                ], $result->lines),
            ],
        ]);
    }
}
