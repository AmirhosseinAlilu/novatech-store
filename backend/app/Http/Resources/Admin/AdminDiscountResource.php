<?php

namespace App\Http\Resources\Admin;

use App\Models\Discount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The management view of a discount campaign.
 *
 * `applicable_items` resolves the polymorphic target to a friendly label —
 * the admin edit screen needs "the Samsung category" not "applicable_id 42".
 * `is_expired` and `remaining_uses` are the two states a manager scans the
 * list for, computed here so a row never needs a second round trip.
 *
 * @mixin Discount
 */
final class AdminDiscountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'type' => $this->type,
            'value' => $this->value,
            'min_order_amount' => $this->min_order_amount,
            'max_discount_amount' => $this->max_discount_amount,
            'starts_at' => $this->starts_at?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'usage_limit' => $this->usage_limit,
            'usage_count' => $this->usage_count,
            'is_active' => $this->is_active,
            'is_expired' => ! $this->isWithinWindow(),
            'remaining_uses' => $this->remainingUses(),
            'applicable_items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'type' => class_basename($item->applicable_type),
                'target_id' => $item->applicable_id,
                'label' => $item->applicable?->name ?? $item->applicable?->title ?? "#{$item->applicable_id}",
            ])),
            'created_by' => $this->created_by,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
