@extends('emails.layout')

@section('content')
<h1 style="margin:0 0 16px;font-size:20px;color:#059669;">Review Approved</h1>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
    Your review for "{{ $review->product->name }}" has been published and is now visible on the product page.
</p>

<p style="margin:20px 0 0;text-align:center;">
    <a href="{{ $url }}" style="display:inline-block;background:#1a56db;color:#ffffff;text-decoration:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:bold;">
        View Reviews
    </a>
</p>
@endsection
