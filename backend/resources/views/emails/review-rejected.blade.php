@extends('emails.layout')

@section('content')
<h1 style="margin:0 0 16px;font-size:20px;color:#dc2626;">Review Not Approved</h1>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
    Your review for "{{ $review->product->name }}" was reviewed by our moderation team and could not be approved. Reason: "{{ $reason }}".
</p>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
    You can edit and resubmit your review for another evaluation.
</p>

<p style="margin:20px 0 0;text-align:center;">
    <a href="{{ $url }}" style="display:inline-block;background:#1a56db;color:#ffffff;text-decoration:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:bold;">
        Edit Review
    </a>
</p>
@endsection
