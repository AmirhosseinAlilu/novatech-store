<?php

namespace App\Http\Controllers\Api\V1\Admin\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Messaging\MessageSuppression;
use App\Services\AuditLogger;
use App\Services\Messaging\PhoneNumber;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class StoreSuppressionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'channel' => ['required', 'string', 'in:sms,email'],
            'recipient' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:3', 'max:32'],
        ]);

        $channel = (string) $request->input('channel');
        $recipient = (string) $request->input('recipient');
        $reason = (string) $request->input('reason');
        $secret = (string) config('messaging.hash_key', config('app.key'));

        if ($channel === 'sms') {
            $phone = PhoneNumber::parse($recipient);
            if (! $phone) {
                return ApiResponse::error('invalid_phone', 'Please enter a valid phone number.', 422, 'recipient');
            }
            $recipientHash = $phone->hash($secret);
        } else {
            $email = Str::lower(trim($recipient));
            $recipientHash = hash_hmac('sha256', "email:{$email}", $secret);
        }

        $suppression = MessageSuppression::updateOrCreate(
            [
                'channel' => $channel,
                'recipient_hash' => $recipientHash,
            ],
            [
                'reason' => $reason,
                'source' => 'admin_manual',
                'created_at' => now(),
            ]
        );

        AuditLogger::record(
            action: 'messaging.suppression_added',
            entityType: 'message_suppressions',
            entityId: $suppression->id,
            userId: $request->user()->id,
            metadata: [
                'channel' => $channel,
                'reason' => $reason,
            ]
        );

        return ApiResponse::created($suppression);
    }
}
