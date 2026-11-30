<?php

namespace App\Http\Controllers\Api\V1\Admin\Returns;

use App\Actions\Returns\TransitionReturnStatusAction;
use App\Enums\InspectionResult;
use App\Enums\RefundType;
use App\Enums\RestockDisposition;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Returns\InspectReturnRequest;
use App\Http\Resources\Returns\AdminReturnRequestResource;
use App\Models\InventoryTransaction;
use App\Models\Orders\Payment;
use App\Models\ProductVariant;
use App\Models\Returns\ReturnItem;
use App\Models\Returns\ReturnRequest;
use App\Services\Returns\DTOs\ReturnLineInput;
use App\Services\Returns\RefundCalculator;
use App\Services\Returns\RefundLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class InspectReturnController extends Controller
{
    public function __invoke(
        InspectReturnRequest $request,
        ReturnRequest $returnRequest,
        RefundCalculator $calculator,
        RefundLedger $ledger,
        TransitionReturnStatusAction $transitionAction
    ): JsonResponse {
        $user = $request->user();

        $order = $returnRequest->order()->with('items')->firstOrFail();
        $payment = Payment::where('order_id', $order->id)
            ->where('status', '!=', 'failed')
            ->latest()
            ->firstOrFail();

        $returnRequest->loadMissing(['items.orderItem.variant']);
        $itemsMap = $returnRequest->items->keyBy('id');

        $inputItems = $request->input('items', []);

        DB::transaction(function () use (
            $request,
            $returnRequest,
            $order,
            $payment,
            $user,
            $itemsMap,
            $inputItems,
            $calculator,
            $ledger,
            $transitionAction
        ): void {
            // 1. Prepare calculator line inputs and update inspection values on items
            $lineInputs = [];

            foreach ($inputItems as $itemInput) {
                /** @var ReturnItem|null $returnItem */
                $returnItem = $itemsMap->get($itemInput['return_item_id']);
                if (! $returnItem) {
                    continue;
                }

                $orderItem = $returnItem->orderItem;
                if (! $orderItem) {
                    continue;
                }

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

                $qtyAccepted = (int) $itemInput['quantity_accepted'];
                $deduction = (int) ($itemInput['deduction_amount'] ?? 0);

                $lineInputs[] = new ReturnLineInput(
                    orderItemId: $orderItem->id,
                    orderedQuantity: (int) $orderItem->quantity,
                    lineTotal: (int) $orderItem->line_total,
                    previouslyRefundedQuantity: $priorQty,
                    previouslyRefundedGross: $priorAmount,
                    acceptingQuantity: $qtyAccepted,
                    deductionAmount: $deduction,
                    isSellerFault: $returnItem->reason_code?->isSellerFault() ?? false,
                );

                $returnItem->update([
                    'quantity_received' => (int) $itemInput['quantity_received'],
                    'quantity_accepted' => $qtyAccepted,
                    'inspection_result' => InspectionResult::from($itemInput['inspection_result']),
                    'restock_disposition' => RestockDisposition::from($itemInput['restock_disposition']),
                    'deduction_amount' => $deduction,
                    'deduction_reason_code' => $itemInput['deduction_reason_code'] ?? null,
                    'note' => $itemInput['note'] ?? $returnItem->note,
                ]);
            }

            // 2. Run calculator
            $orderTotalItemsCount = (int) $order->items->sum('quantity');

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

            $calcResult = $calculator->calculate(
                lines: $lineInputs,
                shippingTotal: (int) $order->shipping_total,
                shippingAlreadyRefunded: $shippingAlreadyRefunded,
                allOrderGoodsCompleted: $allLinesCompleted,
                adminShippingOverride: $overrideShipping,
                paidPaymentAmount: (int) $payment->amount,
                committedRefunds: $committedRefunds,
            );

            // 3. Update return items with line gross and net refund amounts
            $calcLinesByOrderItemId = collect($calcResult->lines)->keyBy('orderItemId');
            foreach ($returnRequest->items as $item) {
                $lineResult = $calcLinesByOrderItemId->get($item->order_item_id);
                if ($lineResult) {
                    $item->update([
                        'gross_amount' => $lineResult->grossAmount,
                        'net_amount' => $lineResult->netAmount,
                    ]);
                }
            }

            // 4. Restock inventory for items with restock disposition
            foreach ($returnRequest->items as $item) {
                if ($item->restock_disposition === RestockDisposition::Restock && (int) $item->quantity_accepted > 0) {
                    $variant = ProductVariant::find($item->orderItem?->variant_id);
                    if ($variant !== null) {
                        $alreadyRestocked = InventoryTransaction::where('return_item_id', $item->id)
                            ->where('type', InventoryTransaction::TYPE_RESTOCK)
                            ->exists();

                        if (! $alreadyRestocked) {
                            $stockBefore = (int) $variant->stock;
                            $qty = (int) $item->quantity_accepted;
                            $stockAfter = $stockBefore + $qty;

                            $variant->increment('stock', $qty);

                            InventoryTransaction::create([
                                'variant_id' => $variant->id,
                                'type' => InventoryTransaction::TYPE_RESTOCK,
                                'quantity' => $qty,
                                'return_item_id' => $item->id,
                                'stock_before' => $stockBefore,
                                'stock_after' => $stockAfter,
                                'reserved_before' => (int) $variant->reserved,
                                'reserved_after' => (int) $variant->reserved,
                            ]);
                        }
                    }
                }
            }

            // 5. Update return request fields
            $returnRequest->update([
                'refund_shipping' => $request->has('refund_shipping') ? $request->boolean('refund_shipping') : ($calcResult->shippingRefund > 0),
                'shipping_override_reason' => $request->input('shipping_override_reason'),
                'inspected_at' => now(),
            ]);

            // 6. Transition & ledger reservation
            if ($calcResult->totalRefund > 0) {
                $ledger->reserve(
                    order: $order,
                    payment: $payment,
                    amount: $calcResult->totalRefund,
                    type: RefundType::Return,
                    returnRequest: $returnRequest,
                    reasonCode: 'return_approved',
                    note: "Approved refund for return {$returnRequest->number}",
                    requestedBy: $user->id,
                );

                $formattedRefund = number_format($calcResult->totalRefund / 100, 2);

                $transitionAction->execute(
                    returnRequest: $returnRequest,
                    to: ReturnStatus::RefundPending,
                    actorType: 'admin',
                    actorId: $user->id,
                    note: "Inspection completed. Refund of \${$formattedRefund} is pending processing."
                );
            } else {
                $transitionAction->execute(
                    returnRequest: $returnRequest,
                    to: ReturnStatus::ClosedNoRefund,
                    actorType: 'admin',
                    actorId: $user->id,
                    note: 'Inspection completed. Closed with no refund amount.'
                );

                $returnRequest->update([
                    'closed_at' => now(),
                ]);
            }
        });

        $returnRequest->refresh();
        $returnRequest->loadMissing(['order', 'user', 'items.orderItem.product', 'images', 'histories', 'refund']);

        return (new AdminReturnRequestResource($returnRequest))->response();
    }
}
