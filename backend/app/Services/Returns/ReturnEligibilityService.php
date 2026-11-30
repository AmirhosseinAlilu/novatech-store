<?php

namespace App\Services\Returns;

use App\Enums\OrderStatus;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Models\Orders\Order;
use App\Models\Orders\OrderItem;
use App\Models\Returns\ReturnItem;
use App\Services\Settings\SettingService;
use Carbon\Carbon;

final class ReturnEligibilityService
{
    public function __construct(
        private readonly SettingService $settings
    ) {}

    /**
     * Check if an order and each of its items are eligible for return.
     *
     * @return array<string, mixed>
     */
    public function checkOrderEligibility(Order $order): array
    {
        $enabled = (bool) $this->settings->get('returns.enabled', config('returns.enabled', true));
        if (! $enabled) {
            return [
                'order_number' => $order->number,
                'is_eligible' => false,
                'blocker' => [
                    'code' => 'returns_disabled',
                    'message' => 'Returns are currently disabled.',
                ],
                'delivered_at' => null,
                'items' => [],
                'reasons' => [],
                'conditions' => [],
            ];
        }

        if ($order->status !== OrderStatus::Delivered) {
            return [
                'order_number' => $order->number,
                'is_eligible' => false,
                'blocker' => [
                    'code' => 'order_not_delivered',
                    'message' => 'Only delivered orders are eligible for return.',
                ],
                'delivered_at' => null,
                'items' => [],
                'reasons' => [],
                'conditions' => [],
            ];
        }

        $deliveredAt = $order->delivered_at;
        if ($deliveredAt === null) {
            return [
                'order_number' => $order->number,
                'is_eligible' => false,
                'blocker' => [
                    'code' => 'delivery_date_missing',
                    'message' => 'Order delivery date is not recorded.',
                ],
                'delivered_at' => null,
                'items' => [],
                'reasons' => [],
                'conditions' => [],
            ];
        }

        $defaultWindowDays = (int) $this->settings->get('returns.window_days', config('returns.window_days', 7));

        $order->loadMissing(['items.product']);

        $itemEligibilities = [];
        $hasAnyEligible = false;

        foreach ($order->items as $item) {
            $itemResult = $this->checkItemEligibility($item, $deliveredAt, $defaultWindowDays);
            $itemEligibilities[] = $itemResult;
            if ($itemResult['is_returnable']) {
                $hasAnyEligible = true;
            }
        }

        $reasons = collect(ReturnReason::cases())->map(fn (ReturnReason $r) => [
            'value' => $r->value,
            'label' => $r->label(),
            'requires_evidence' => $r->requiresEvidence(),
        ])->values()->all();

        $conditions = collect(ReturnCondition::cases())->map(fn (ReturnCondition $c) => [
            'value' => $c->value,
            'label' => $c->label(),
        ])->values()->all();

        return [
            'order_number' => $order->number,
            'is_eligible' => $hasAnyEligible,
            'blocker' => $hasAnyEligible ? null : [
                'code' => 'no_eligible_items',
                'message' => 'None of the items in this order are eligible for return or their return window has expired.',
            ],
            'delivered_at' => $deliveredAt->toIso8601String(),
            'items' => $itemEligibilities,
            'reasons' => $reasons,
            'conditions' => $conditions,
        ];
    }

    /**
     * Check single order item eligibility.
     *
     * @return array<string, mixed>
     */
    public function checkItemEligibility(OrderItem $item, Carbon $deliveredAt, int $defaultWindowDays): array
    {
        $isReturnableSnapshot = $item->returnable_snapshot ?? $item->product?->is_returnable ?? true;
        if (! $isReturnableSnapshot) {
            return [
                'order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name ?? $item->product?->name ?? 'Product',
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'available_quantity' => 0,
                'unit_price' => (int) $item->unit_price,
                'line_total' => (int) $item->line_total,
                'is_returnable' => false,
                'blocker' => [
                    'code' => 'non_returnable',
                    'message' => 'This item is non-returnable under store policy.',
                ],
                'window_days' => 0,
                'days_left' => 0,
                'expires_at' => null,
            ];
        }

        $windowDays = $item->return_window_days_snapshot ?? $item->product?->return_window_days ?? $defaultWindowDays;
        $expiresAt = $deliveredAt->copy()->addDays($windowDays)->endOfDay();
        $isWindowExpired = $expiresAt->isPast();

        if ($isWindowExpired) {
            return [
                'order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name ?? $item->product?->name ?? 'Product',
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'available_quantity' => 0,
                'unit_price' => (int) $item->unit_price,
                'line_total' => (int) $item->line_total,
                'is_returnable' => false,
                'blocker' => [
                    'code' => 'window_expired',
                    'message' => "The {$windowDays}-day return window for this item has expired.",
                ],
                'window_days' => $windowDays,
                'days_left' => 0,
                'expires_at' => $expiresAt->toIso8601String(),
            ];
        }

        // Calculate already returned / pending returned quantity
        $alreadyReturnedOrActive = (int) ReturnItem::query()
            ->where('order_item_id', $item->id)
            ->whereHas('returnRequest', function ($q) {
                $q->whereNotIn('status', [
                    ReturnStatus::Rejected,
                    ReturnStatus::Cancelled,
                    ReturnStatus::ClosedNoRefund,
                ]);
            })
            ->sum('quantity');

        $availableQuantity = max(0, $item->quantity - $alreadyReturnedOrActive);

        if ($availableQuantity <= 0) {
            return [
                'order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name ?? $item->product?->name ?? 'Product',
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'available_quantity' => 0,
                'unit_price' => (int) $item->unit_price,
                'line_total' => (int) $item->line_total,
                'is_returnable' => false,
                'blocker' => [
                    'code' => 'already_returned',
                    'message' => 'All purchased units of this item have already been returned or have an active return request.',
                ],
                'window_days' => $windowDays,
                'days_left' => max(0, (int) now()->diffInDays($expiresAt, false)),
                'expires_at' => $expiresAt->toIso8601String(),
            ];
        }

        $daysLeft = max(0, (int) now()->diffInDays($expiresAt, false));

        return [
            'order_item_id' => $item->id,
            'product_id' => $item->product_id,
            'product_name' => $item->product_name ?? $item->product?->name ?? 'Product',
            'sku' => $item->sku,
            'quantity' => $item->quantity,
            'available_quantity' => $availableQuantity,
            'unit_price' => (int) $item->unit_price,
            'line_total' => (int) $item->line_total,
            'is_returnable' => true,
            'blocker' => null,
            'window_days' => $windowDays,
            'days_left' => $daysLeft,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }
}
