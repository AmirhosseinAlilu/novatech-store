<?php

namespace App\Services\Messaging\Gateways;

use App\Models\Messaging\SmsMessage;

interface SmsGatewayInterface
{
    /**
     * Send an SMS message through the provider.
     */
    public function send(SmsMessage $message): SmsResult;

    /**
     * Retrieve the remaining account balance/credit in USD cents, if supported.
     */
    public function balance(): ?int;
}
