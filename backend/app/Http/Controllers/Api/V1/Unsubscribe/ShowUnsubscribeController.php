<?php

namespace App\Http\Controllers\Api\V1\Unsubscribe;

use App\Http\Controllers\Controller;
use App\Models\Messaging\MessageSuppression;
use App\Models\Messaging\SmsMessage;
use App\Models\User;
use App\Services\Messaging\UnsubscribeToken;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class ShowUnsubscribeController extends Controller
{
    public function __invoke(string $token): JsonResponse
    {
        $parsed = UnsubscribeToken::parse($token);
        if (! $parsed) {
            return ApiResponse::error('invalid_token', 'The unsubscribe link is invalid or has expired.', 422);
        }

        $channel = $parsed['channel'];
        $recipientHash = $parsed['recipient_hash'];

        // Determine masked display format
        $masked = null;
        if ($channel === 'sms') {
            $user = User::all()->first(fn ($u) => $u->hasVerifiedPhone() && \App\Services\Messaging\PhoneNumber::parse($u->verified_phone)?->hash((string) config('messaging.hash_key', config('app.key'))) === $recipientHash);
            if ($user && $user->verified_phone) {
                $masked = \App\Services\Messaging\PhoneNumber::parse($user->verified_phone)?->masked();
            } else {
                $masked = SmsMessage::where('recipient_hash', $recipientHash)->value('recipient_masked') ?? '***';
            }
        } else {
            $masked = 'Valued Customer';
        }

        $isUnsubscribed = MessageSuppression::where('channel', $channel)
            ->where('recipient_hash', $recipientHash)
            ->exists();

        return ApiResponse::success([
            'channel' => $channel,
            'recipient_masked' => $masked,
            'is_unsubscribed' => $isUnsubscribed,
        ]);
    }
}
