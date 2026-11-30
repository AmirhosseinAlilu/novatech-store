<?php

namespace App\Http\Resources\Returns;

use App\Models\Returns\ReturnRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReturnRequest
 */
final class ReturnRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'order_id' => $this->order_id,
            'order_number' => $this->order?->number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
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
            'items' => ReturnItemResource::collection($this->whenLoaded('items')),
            'images' => ReturnImageResource::collection($this->whenLoaded('images')),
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
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
