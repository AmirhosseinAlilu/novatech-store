<?php

namespace App\Http\Controllers\Api\V1\Orders;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Orders\Order;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/orders/{order}/invoice
 *
 * The invoice document — the same numbers the order carries, rendered as
 * something printable. Only exists for a paid or later order: an invoice for
 * an unpaid order is not a document, it is a quote.
 */
final class ShowInvoiceController extends Controller
{
    private const INVOICEABLE = [
        OrderStatus::Paid,
        OrderStatus::Processing,
        OrderStatus::Packed,
        OrderStatus::Shipped,
        OrderStatus::Delivered,
        OrderStatus::Refunded,
    ];

    public function __invoke(Request $request, string $number): JsonResponse
    {
        $order = Order::query()
            ->where('number', $number)
            ->with('items', 'payments')
            ->firstOrFail();

        if ($order->user_id !== $request->user()->id) {
            abort(404);
        }

        if (! in_array($order->status, self::INVOICEABLE, true)) {
            return ApiResponse::error('invoice_not_available', 'An invoice is not available for this order.', 409);
        }

        $payment = $order->payments->sortByDesc('id')->firstWhere('status', \App\Enums\PaymentStatus::Successful);
        $seller = config('shop.seller');

        return ApiResponse::success([
            'invoice_number' => 'INV-'.$order->number,
            'issued_at' => $order->paid_at?->toISOString(),
            'refunded' => $order->status === OrderStatus::Refunded,
            'seller' => [
                'name' => $seller['name'],
                'legal_name' => $seller['legal_name'],
                'economic_code' => $seller['economic_code'],
                'national_id' => $seller['national_id'],
                'address' => $seller['address'],
                'phone' => $seller['phone'],
                'email' => $seller['email'],
                'website' => $seller['website'],
            ],
            'buyer' => [
                'name' => $order->address_recipient_name,
                'phone' => $order->address_recipient_phone,
                'province' => $order->address_province,
                'city' => $order->address_city,
                'address_line' => $order->address_line,
                'postal_code' => $order->address_postal_code,
            ],
            'items' => $order->items->map(fn ($item): array => [
                'name' => $item->product_name,
                'variant_label' => $item->variant_label,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_discount' => $item->line_discount,
                'coupon_discount' => $item->coupon_discount,
                'line_total' => $item->line_total,
            ])->values()->all(),
            'totals' => [
                'subtotal' => $order->subtotal,
                'product_discount_total' => $order->product_discount_total,
                'coupon_discount_total' => $order->coupon_discount_total,
                'coupon_code' => $order->coupon_code,
                'shipping_total' => $order->shipping_total,
                'tax_total' => $order->tax_total,
                'grand_total' => $order->grand_total,
            ],
            'payment' => $payment !== null ? [
                'method' => $payment->gateway,
                'paid_at' => $payment->paid_at?->toISOString(),
                'masked_reference' => '…'.substr($payment->reference, -4),
            ] : null,
            'footer_note' => $seller['invoice_footer_note'],
        ]);
    }
}
