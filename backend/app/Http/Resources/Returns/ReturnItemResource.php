<?php

namespace App\Http\Resources\Returns;

use App\Models\Returns\ReturnItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReturnItem
 */
final class ReturnItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_item_id' => $this->order_item_id,
            'product_name' => $this->orderItem?->product_name ?? $this->orderItem?->product?->name,
            'sku' => $this->orderItem?->sku,
            'quantity' => $this->quantity,
            'reason' => $this->reason_code?->value,
            'reason_label' => $this->reason_code?->label(),
            'condition' => $this->condition?->value,
            'condition_label' => $this->condition?->label(),
            'customer_comment' => $this->note,
            'quantity_received' => $this->quantity_received,
            'quantity_accepted' => $this->quantity_accepted,
            'inspection_result' => $this->inspection_result?->value,
            'restock_disposition' => $this->restock_disposition?->value,
            'gross_amount' => $this->gross_amount,
            'deduction_amount' => $this->deduction_amount,
            'deduction_reason_code' => $this->deduction_reason_code,
            'net_amount' => $this->net_amount,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
