@extends('emails.layout')

@section('content')
<h1 style="margin:0 0 16px;font-size:20px;color:#dc2626;">Order Cancelled</h1>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
    Order <span style="font-family:monospace;">#{{ $order->number }}</span>
    @if($reason === 'expired') was cancelled because the payment window expired.@else has been cancelled.@endif
    All reserved items have been returned to stock.
</p>

<p style="margin:20px 0 0;text-align:center;">
    <a href="{{ config('shop.frontend_url') }}" style="display:inline-block;background:#1a56db;color:#ffffff;text-decoration:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:bold;">
        Return to Store
    </a>
</p>
@endsection
