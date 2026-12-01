<?php

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Models\Orders\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The list-page order card — the fields the customer needs to pick an order
 * out of a list, nothing else.
 *
 * @mixin Order
 */
final class OrderListItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isPayable = $this->isPayable() && $this->gatewaysAvailable();

        return [
            'number' => $this->number,
            'status' => $this->status->value,
            'status_label' => $this->status->value,
            'grand_total' => $this->grand_total,
            'items_count' => $this->items_count ?? $this->items->count(),
            'items_preview' => $this->items->take(3)->map(fn ($item): array => [
                'name' => $item->product_name,
                'image_url' => $item->imageUrl(),
            ])->values()->all(),
            'placed_at' => $this->placed_at?->toISOString(),
            'expires_at' => $this->status === OrderStatus::AwaitingPayment
                ? $this->expires_at?->toISOString()
                : null,
            'can_pay' => $isPayable,
            'can_cancel' => $this->isCancellable(),
        ];
    }

    /**
     * Whether at least one payment gateway is enabled — a payable order
     * whose only gateway is down should not advertise a pay button.
     */
    private function gatewaysAvailable(): bool
    {
        $gateways = config('shop.payment.gateways', []);
        foreach ($gateways as $code => $settings) {
            if (($settings['enabled'] ?? false)
                && ! ($code === 'mock' && app()->environment('production') && ! (bool) config('shop.demo_mode'))) {
                return true;
            }
        }

        return false;
    }
}
