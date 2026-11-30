<?php

namespace App\Services\Messaging\Gateways;

use App\Models\Messaging\SmsMessage;

final class NullSmsGateway implements SmsGatewayInterface
{
    public function send(SmsMessage $message): SmsResult
    {
        return SmsResult::success(
            providerMessageId: 'null_' . uniqid('', true),
            segments: 1,
            cost: 0
        );
    }

    public function balance(): ?int
    {
        return null;
    }
}
