<?php

namespace App\Http\Resources\Admin;

use App\Models\Orders\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class AdminOrderDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'currency' => $this->currency,

            // Financial breakdown
            'subtotal' => $this->subtotal,
            'product_discount_total' => $this->product_discount_total,
            'coupon_discount_total' => $this->coupon_discount_total,
            'shipping_total' => $this->shipping_total,
            'tax_total' => $this->tax_total,
            'grand_total' => $this->grand_total,
            'coupon_code' => $this->coupon_code,

            // Customer details
            'customer_name' => $this->customer_name,
            'customer_email' => $this->customer_email,
            'customer_phone' => $this->customer_phone,
            'customer_note' => $this->customer_note,

            // Shipping address
            'address' => [
                'recipient_name' => $this->address_recipient_name,
                'recipient_phone' => $this->address_recipient_phone,
                'province' => $this->address_province,
                'city' => $this->address_city,
                'line' => $this->address_line,
                'postal_code' => $this->address_postal_code,
                'plaque' => $this->address_plaque,
                'unit' => $this->address_unit,
            ],

            // Shipping method
            'shipping_method' => [
                'code' => $this->shipping_method_code,
                'name' => $this->shipping_method_name,
                'cost' => $this->shipping_cost,
            ],

            // Items
            'items' => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product_name' => $item->product_name,
                'variant_name' => $item->variant_name,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'unit_discount' => $item->unit_discount,
                'line_total' => $item->line_total,
                'image_url' => $item->imageUrl(),
            ]),

            // Payments
            'payments' => $this->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'transaction_id' => $payment->transaction_id,
                'gateway' => $payment->gateway,
                'amount' => $payment->amount,
                'status' => $payment->status->value,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'created_at' => $payment->created_at->toIso8601String(),
            ]),

            // Status history
            'histories' => $this->histories->map(fn ($history) => [
                'id' => $history->id,
                'status' => $history->status->value,
                'status_label' => $history->status->label(),
                'note' => $history->note,
                'user_name' => $history->user?->name,
                'created_at' => $history->created_at->toIso8601String(),
            ]),

            // Notes
            'notes' => $this->notes->map(fn ($note) => [
                'id' => $note->id,
                'note' => $note->note,
                'user_name' => $note->user->name,
                'created_at' => $note->created_at->toIso8601String(),
            ]),

            // Shipment
            'shipment' => $this->shipment ? [
                'id' => $this->shipment->id,
                'carrier' => $this->shipment->carrier,
                'tracking_number' => $this->shipment->tracking_number,
                'shipped_at' => $this->shipment->shipped_at?->toIso8601String(),
                'delivered_at' => $this->shipment->delivered_at?->toIso8601String(),
            ] : null,

            // Timestamps
            'placed_at' => $this->placed_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
