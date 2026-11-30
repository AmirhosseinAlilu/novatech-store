@extends('emails.layout')

@section('content')
<h1 style="margin:0 0 16px;font-size:20px;color:#1a56db;">Order Shipped</h1>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
    Order <span style="font-family:monospace;">#{{ $order->number }}</span> has been handed over to the carrier.
</p>

@if($carrier)
<p style="margin:0 0 8px;font-size:14px;color:#374151;">
    <strong>Carrier:</strong> {{ $carrier }}
</p>
@endif
@if($tracking_code)
<p style="margin:0 0 16px;font-size:14px;color:#374151;">
    <strong>Tracking Number:</strong> <span style="font-family:monospace;">{{ $tracking_code }}</span>
</p>
@endif

<p style="margin:20px 0 0;text-align:center;">
    <a href="{{ $url }}" style="display:inline-block;background:#1a56db;color:#ffffff;text-decoration:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:bold;">
        View Order
    </a>
</p>
@endsection
