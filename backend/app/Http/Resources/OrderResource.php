<?php

namespace App\Http\Resources;

use App\Models\Orders\Order;
use App\Support\Orders\OrderTimelinePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The shape of an order — the customer's own order, snapshots and all.
 *
 * @mixin Order
 */
final class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latestPayment = $this->payments->sortByDesc('id')->first();

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'currency' => $this->currency,
            'subtotal' => $this->subtotal,
            'product_discount_total' => $this->product_discount_total,
            'coupon_discount_total' => $this->coupon_discount_total,
            'coupon_code' => $this->coupon_code,
            'shipping_total' => $this->shipping_total,
            'tax_total' => $this->tax_total,
            'grand_total' => $this->grand_total,
            'refunded_total' => (int) ($this->refunded_total ?? 0),
            'net_total' => max(0, (int) $this->grand_total - (int) ($this->refunded_total ?? 0)),
            'refund_state' => (int) ($this->refunded_total ?? 0) > 0
                ? ((int) $this->refunded_total >= (int) $this->grand_total ? 'full' : 'partial')
                : 'none',
            'shipping' => [
                'method_code' => $this->shipping_method_code,
                'method_name' => $this->shipping_method_name,
                'cost' => $this->shipping_cost,
            ],
            'address' => [
                'recipient_name' => $this->address_recipient_name,
                'recipient_phone' => $this->address_recipient_phone,
                'province' => $this->address_province,
                'city' => $this->address_city,
                'address_line' => $this->address_line,
                'postal_code' => $this->address_postal_code,
                'plaque' => $this->address_plaque,
                'unit' => $this->address_unit,
            ],
            'customer' => [
                'name' => $this->customer_name,
                'email' => $this->customer_email,
                'phone' => $this->customer_phone,
            ],
            'customer_note' => $this->customer_note,
            'expires_at' => $this->expires_at?->toISOString(),
            'placed_at' => $this->placed_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'items' => $this->items->map(fn ($item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'variant_id' => $item->variant_id,
                'product_name' => $item->product_name,
                'variant_label' => $item->variant_label,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'original_unit_price' => $item->original_unit_price,
                'line_subtotal' => $item->line_subtotal,
                'line_discount' => $item->line_discount,
                'coupon_discount' => $item->coupon_discount,
                'tax_amount' => $item->tax_amount,
                'line_total' => $item->line_total,
                'product_slug' => $this->productSlugFor($item),
                'image_url' => $item->image_path,
                'attributes' => $item->attributes,
            ])->values()->all(),
            'payment' => $latestPayment !== null ? [
                'status' => $latestPayment->status->value,
                'gateway' => $latestPayment->gateway,
                'amount' => $latestPayment->amount,
                'paid_at' => $latestPayment->paid_at?->toISOString(),
                'attempts_count' => $this->payments->count(),
            ] : null,
            'timeline' => OrderTimelinePresenter::for($this->resource),
            'shipment' => $this->shipment ? [
                'carrier' => $this->shipment->carrier,
                'tracking_code' => $this->shipment->tracking_code,
                'shipped_at' => $this->shipment->shipped_at?->toISOString(),
                'delivered_at' => $this->shipment->delivered_at?->toISOString(),
            ] : null,
            'can_pay' => $this->isPayable() && $this->gatewaysAvailable(),
            'can_cancel' => $this->isCancellable(),
            'can_request_return' => $this->status === \App\Enums\OrderStatus::Delivered && (int) ($this->refunded_total ?? 0) < (int) $this->grand_total,
            'delivered_at' => $this->delivered_at?->toISOString() ?? $this->shipment?->delivered_at?->toISOString(),
            'returns' => \App\Http\Resources\Returns\ReturnRequestResource::collection($this->whenLoaded('returns')),
            'invoice_available' => in_array($this->status, [
                \App\Enums\OrderStatus::Paid,
                \App\Enums\OrderStatus::Processing,
                \App\Enums\OrderStatus::Packed,
                \App\Enums\OrderStatus::Shipped,
                \App\Enums\OrderStatus::Delivered,
                \App\Enums\OrderStatus::Refunded,
            ], true),
        ];
    }

    /**
     * The product slug for linking — only when the product still exists and
     * is published, so a delisted product's name doesn't link to a 404.
     */
    private function productSlugFor($item): ?string
    {
        $product = $item->product;
        if ($product === null || $product->deleted_at !== null || $product->status->value !== 'active') {
            return null;
        }
        return $product->slug;
    }

    private function gatewaysAvailable(): bool
    {
        foreach (config('shop.payment.gateways', []) as $code => $settings) {
            if (($settings['enabled'] ?? false)
                && ! ($code === 'mock' && app()->environment('production') && ! (bool) config('shop.demo_mode'))) {
                return true;
            }
        }
        return false;
    }
}
