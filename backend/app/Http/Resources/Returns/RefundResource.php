<?php

namespace App\Http\Resources\Returns;

use App\Models\Returns\Refund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Refund
 */
final class RefundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'order_number' => $this->order?->number,
            'payment_id' => $this->payment_id,
            'return_request_id' => $this->return_request_id,
            'return_request_number' => $this->returnRequest?->number,
            'type' => $this->type?->value,
            'amount' => (int) $this->amount,
            'amount_cents' => (int) $this->amount,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'method' => $this->method,
            'gateway_reference' => $this->gateway_reference,
            'external_reference' => $this->external_reference,
            'reason_code' => $this->reason_code,
            'note' => $this->note,
            'failure_reason' => $this->failure_reason,
            'attempts' => (int) $this->attempts,
            'requested_by' => $this->requested_by,
            'completed_by' => $this->completed_by,
            'succeeded_at' => $this->succeeded_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
