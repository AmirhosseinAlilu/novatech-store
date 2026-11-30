<?php

namespace App\Http\Controllers\Api\V1\Admin\Messaging;

use App\Http\Controllers\Controller;
use App\Jobs\SendSmsJob;
use App\Models\Messaging\SmsMessage;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ResendSmsMessageController extends Controller
{
    public function __invoke(int $id, Request $request): JsonResponse
    {
        $message = SmsMessage::findOrFail($id);

        if ($message->purpose === 'otp') {
            return ApiResponse::error('cannot_resend_otp', 'One-time verification code messages cannot be resent.', 422);
        }

        if ($message->purpose === 'marketing') {
            return ApiResponse::error('cannot_resend_marketing', 'Promotional marketing messages cannot be resent.', 422);
        }

        if ($message->status !== 'failed') {
            return ApiResponse::error('not_failed', 'Only failed messages can be resent.', 422);
        }

        $message->update([
            'status' => 'queued',
            'error' => null,
        ]);

        SendSmsJob::dispatch($message->id);

        AuditLogger::record(
            action: 'messaging.sms_resend',
            entityType: 'sms_messages',
            entityId: $message->id,
            userId: $request->user()->id,
            metadata: [
                'purpose' => $message->purpose,
                'recipient_masked' => $message->recipient_masked,
            ]
        );

        return ApiResponse::success($message);
    }
}
