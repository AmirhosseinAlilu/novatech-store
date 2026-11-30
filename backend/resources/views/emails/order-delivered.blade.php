@extends('emails.layout')

@section('content')
<h1 style="margin:0 0 16px;font-size:20px;color:#059669;">Order Delivered</h1>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
    Order <span style="font-family:monospace;">#{{ $order->number }}</span> has been delivered. We hope you enjoy your purchase!
</p>

<p style="margin:20px 0 0;text-align:center;">
    <a href="{{ $url }}" style="display:inline-block;background:#1a56db;color:#ffffff;text-decoration:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:bold;">
        View Order
    </a>
</p>
@endsection
