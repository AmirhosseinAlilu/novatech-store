@extends('emails.layout')

@section('content')
<h1 style="margin:0 0 16px;font-size:20px;color:#dc2626;">Payment Failed</h1>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
    Payment for order <span style="font-family:monospace;">#{{ $order->number }}</span> could not be completed.
    @if($reason === 'cancelled') You cancelled the payment.@else The payment gateway reported an error.@endif
    You can retry your payment while the order remains active.
</p>

<p style="margin:20px 0 0;text-align:center;">
    <a href="{{ $url }}" style="display:inline-block;background:#1a56db;color:#ffffff;text-decoration:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:bold;">
        Retry Payment
    </a>
</p>
@endsection
