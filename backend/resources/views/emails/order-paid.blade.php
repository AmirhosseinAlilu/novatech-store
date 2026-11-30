@extends('emails.layout')

@section('content')
<h1 style="margin:0 0 16px;font-size:20px;color:#059669;">Payment Confirmed</h1>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
    Payment for order <span style="font-family:monospace;">#{{ $order->number }}</span> has been confirmed. Your order is now being processed.
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;border-collapse:collapse;font-size:13px;">
    <thead>
        <tr style="background:#f9fafb;">
            <th style="padding:8px 10px;text-align:left;border-bottom:1px solid #e5e7eb;">Item</th>
            <th style="padding:8px 10px;text-align:center;border-bottom:1px solid #e5e7eb;">Qty</th>
            <th style="padding:8px 10px;text-align:right;border-bottom:1px solid #e5e7eb;">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach($order->items as $item)
        <tr>
            <td style="padding:8px 10px;border-bottom:1px solid #f3f4f6;">{{ $item->product_name }}@if($item->variant_label) — {{ $item->variant_label }}@endif</td>
            <td style="padding:8px 10px;text-align:center;border-bottom:1px solid #f3f4f6;">{{ $item->quantity }}</td>
            <td style="padding:8px 10px;text-align:right;border-bottom:1px solid #f3f4f6;">${{ number_format($item->line_total / 100, 2) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px;margin:12px 0;">
    <tr>
        <td style="padding:4px 0;color:#6b7280;">Subtotal</td>
        <td style="padding:4px 0;text-align:right;">${{ number_format($order->subtotal / 100, 2) }}</td>
    </tr>
    @if($order->product_discount_total > 0)
    <tr>
        <td style="padding:4px 0;color:#059669;">Product Discount</td>
        <td style="padding:4px 0;text-align:right;color:#059669;">−${{ number_format($order->product_discount_total / 100, 2) }}</td>
    </tr>
    @endif
    @if($order->coupon_discount_total > 0)
    <tr>
        <td style="padding:4px 0;color:#059669;">Promo Code Discount</td>
        <td style="padding:4px 0;text-align:right;color:#059669;">−${{ number_format($order->coupon_discount_total / 100, 2) }}</td>
    </tr>
    @endif
    <tr>
        <td style="padding:4px 0;color:#6b7280;">Shipping</td>
        <td style="padding:4px 0;text-align:right;">${{ number_format($order->shipping_total / 100, 2) }}</td>
    </tr>
    @if($order->tax_total > 0)
    <tr>
        <td style="padding:4px 0;color:#6b7280;">Tax</td>
        <td style="padding:4px 0;text-align:right;">${{ number_format($order->tax_total / 100, 2) }}</td>
    </tr>
    @endif
    <tr>
        <td style="padding:10px 0 0;font-size:15px;font-weight:bold;border-top:2px solid #e5e7eb;">Amount Paid</td>
        <td style="padding:10px 0 0;text-align:right;font-size:15px;font-weight:bold;border-top:2px solid #e5e7eb;">${{ number_format($order->grand_total / 100, 2) }}</td>
    </tr>
</table>

<p style="margin:20px 0 0;text-align:center;">
    <a href="{{ $url }}" style="display:inline-block;background:#1a56db;color:#ffffff;text-decoration:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:bold;">
        View Order
    </a>
</p>
@endsection
