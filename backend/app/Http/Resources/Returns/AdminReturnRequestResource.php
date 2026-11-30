<?php

namespace App\Http\Resources\Returns;

use App\Enums\ReturnStatus;
use App\Models\Returns\ReturnRequest;
use App\Services\Returns\CustomerReturnRateCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReturnRequest
 */
final class AdminReturnRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        $actions = [];
        if ($user !== null) {
            $canProcess = $user->hasPermission('returns.process');
            $canRefund = $user->hasPermission('returns.refund');

            if ($canProcess && $this->status === ReturnStatus::Requested) {
                $actions[] = 'approve';
                $actions[] = 'reject';
            }
            if ($canProcess && $this->status === ReturnStatus::Approved) {
                $actions[] = 'mark_received';
                $actions[] = 'cancel';
            }
            if ($canProcess && $this->status === ReturnStatus::Received) {
                $actions[] = 'inspect';
                $actions[] = 'reject';
            }
            if ($canRefund && $this->status === ReturnStatus::RefundPending) {
                $actions[] = 'execute_refund';
            }
            if ($canProcess && in_array($this->status, [ReturnStatus::Received, ReturnStatus::ClosedNoRefund], true)) {
                $actions[] = 'close';
            }
        }

        $customerData = null;
        if ($this->relationLoaded('user') && $this->user !== null) {
            $stats = app(CustomerReturnRateCalculator::class)->calculate($this->user);
            $customerData = [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->verified_phone ?? null,
                'is_high_return_rate' => $stats['is_high_return_rate'],
                'return_rate_percentage' => $stats['return_rate_percentage'],
                'total_orders_count' => $stats['total_orders_count'],
                'returned_orders_count' => $stats['returned_orders_count'],
            ];
        }

        $orderData = null;
        if ($this->relationLoaded('order') && $this->order !== null) {
            $orderData = [
                'id' => $this->order->id,
                'number' => $this->order->number,
                'grand_total' => (int) $this->order->grand_total,
                'refunded_total' => (int) ($this->order->refunded_total ?? 0),
                'shipping_total' => (int) $this->order->shipping_total,
                'status' => $this->order->status->value,
                'status_label' => $this->order->status->label(),
                'delivered_at' => $this->order->delivered_at?->toIso8601String(),
            ];
        }

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'customer_name' => $this->user?->name,
            'order_number' => $this->order?->number,
            'customer_note' => $this->customer_note,
            'admin_note' => $this->admin_note,
            'refund_shipping' => $this->refund_shipping,
            'shipping_override_reason' => $this->shipping_override_reason,
            'return_carrier' => $this->return_carrier,
            'return_tracking_code' => $this->return_tracking_code,
            'customer_shipped_at' => $this->customer_shipped_at?->toIso8601String(),
            'requested_at' => $this->requested_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'received_at' => $this->received_at?->toIso8601String(),
            'inspected_at' => $this->inspected_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'rejection_reason_code' => $this->rejection_reason_code,
            'cancel_reason' => $this->cancel_reason,
            'items_count' => isset($this->items_count) ? $this->items_count : ($this->relationLoaded('items') ? $this->items->count() : null),
            'order' => $orderData,
            'customer' => $customerData,
            'items' => ReturnItemResource::collection($this->whenLoaded('items')),
            'images' => ReturnImageResource::collection($this->whenLoaded('images')),
            'refund' => new RefundResource($this->whenLoaded('refund')),
            'histories' => $this->whenLoaded('histories', function () {
                return $this->histories->map(fn ($h) => [
                    'id' => $h->id,
                    'from_status' => $h->from_status,
                    'to_status' => $h->to_status,
                    'actor_type' => $h->actor_type,
                    'note' => $h->note,
                    'created_at' => $h->created_at?->toIso8601String(),
                ]);
            }),
            'allowed_actions' => $actions,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
