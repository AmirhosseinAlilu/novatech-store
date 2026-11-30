<?php

namespace App\Services\Messaging\Gateways;

use App\Models\Messaging\SmsMessage;
use Illuminate\Support\Facades\Log;

final class LogSmsGateway implements SmsGatewayInterface
{
    public function send(SmsMessage $message): SmsResult
    {
        Log::channel('single')->debug('LogSmsGateway sent message', [
            'sms_id' => $message->id,
            'purpose' => $message->purpose,
            'recipient' => $message->recipient_masked,
            'template' => $message->template,
        ]);

        return SmsResult::success(
            providerMessageId: 'log_' . uniqid('', true),
            segments: $message->segments ?: 1,
            cost: 0
        );
    }

    public function balance(): ?int
    {
        return 1000000;
    }
}
