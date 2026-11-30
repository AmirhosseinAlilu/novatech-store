@extends('emails.layout')

@section('content')
<h1 style="margin:0 0 16px;font-size:20px;color:#1a56db;">Your Question Was Answered</h1>
<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
    Our team has answered your question about "{{ $question->product->name }}".
</p>
<p style="margin:0 0 8px;font-size:13px;color:#6b7280;">Your question:</p>
<blockquote style="margin:0 0 16px;padding:10px 14px;background:#f9fafb;border-left:3px solid #d1d5db;font-size:14px;color:#374151;">
    {{ $question->body }}
</blockquote>

<p style="margin:20px 0 0;text-align:center;">
    <a href="{{ $url }}" style="display:inline-block;background:#1a56db;color:#ffffff;text-decoration:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:bold;">
        View Answer
    </a>
</p>
@endsection
