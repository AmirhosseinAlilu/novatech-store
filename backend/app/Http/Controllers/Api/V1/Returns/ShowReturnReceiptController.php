<?php

namespace App\Http\Controllers\Api\V1\Returns;

use App\Http\Controllers\Controller;
use App\Models\Returns\ReturnRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShowReturnReceiptController extends Controller
{
    public function __invoke(Request $request, ReturnRequest $returnRequest): JsonResponse
    {
        $user = $request->user();

        $isAdmin = $user && method_exists($user, 'hasPermission') && $user->hasPermission('returns.view');
        if (! $isAdmin && (int) $returnRequest->user_id !== (int) $user?->id) {
            abort(403, 'You do not have permission to view this return receipt.');
        }

        $returnRequest->loadMissing([
            'order.user',
            'items.orderItem.product',
            'refund',
        ]);

        $refund = $returnRequest->refund;

        $items = $returnRequest->items
            ->where('quantity_accepted', '>', 0)
            ->map(function ($item) {
                return [
                    'product_name' => $item->orderItem?->product_name ?? $item->orderItem?->product?->name ?? 'Item',
                    'quantity_accepted' => (int) $item->quantity_accepted,
                    'unit_price' => (int) ($item->orderItem?->unit_price ?? 0),
                    'gross_amount' => (int) $item->gross_amount,
                    'deduction_amount' => (int) $item->deduction_amount,
                    'net_amount' => (int) $item->net_amount,
                ];
            })
            ->values();

        $shippingRefund = (int) ($refund ? ($refund->amount - $items->sum('net_amount')) : 0);
        if ($shippingRefund < 0) {
            $shippingRefund = 0;
        }

        $receipt = [
            'return_number' => $returnRequest->number,
            'order_number' => $returnRequest->order?->number,
            'customer_name' => $returnRequest->order?->user?->name ?? 'Valued Customer',
            'customer_phone' => $returnRequest->order?->user?->verified_phone,
            'total_refunded' => (int) ($refund?->amount ?? $items->sum('net_amount')),
            'shipping_refund' => $shippingRefund,
            'items_refund_total' => (int) $items->sum('net_amount'),
            'refund_method' => $refund?->method ?? 'gateway',
            'reference' => $refund?->external_reference ?? $refund?->gateway_reference,
            'status' => $refund?->status?->value ?? $returnRequest->status->value,
            'status_label' => $refund?->status?->label() ?? $returnRequest->status->label(),
            'created_at' => $returnRequest->created_at?->toIso8601String(),
            'completed_at' => ($refund?->succeeded_at ?? $returnRequest->completed_at)?->toIso8601String(),
            'items' => $items,
        ];

        return response()->json(['data' => $receipt]);
    }
}
