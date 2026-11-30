<?php

namespace App\Http\Controllers\Api\V1\Unsubscribe;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Messaging\ConsentService;
use App\Services\Messaging\UnsubscribeToken;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OneClickUnsubscribeController extends Controller
{
    public function __invoke(string $token, Request $request): JsonResponse
    {
        $parsed = UnsubscribeToken::parse($token);
        if (! $parsed) {
            return ApiResponse::error('invalid_token', 'The unsubscribe link is invalid or has expired.', 422);
        }

        $channel = $parsed['channel'];
        $recipientHash = $parsed['recipient_hash'];

        ConsentService::record(
            channel: $channel,
            purpose: 'marketing',
            granted: false,
            source: 'rfc8058_one_click',
            user: null,
            recipient: null,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            recipientHash: $recipientHash
        );

        return ApiResponse::success([
            'status' => 'unsubscribed',
            'channel' => $channel,
        ]);
    }
}
