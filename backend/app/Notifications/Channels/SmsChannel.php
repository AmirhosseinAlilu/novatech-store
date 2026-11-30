<?php

namespace App\Notifications\Channels;

use App\Models\Orders\Order;
use App\Services\Messaging\PhoneNumber;
use App\Services\Messaging\SmsSender;
use Illuminate\Notifications\Notification;

final class SmsChannel
{
    public function __construct(
        private SmsSender $smsSender
    ) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toSms')) {
            return;
        }

        $smsData = $notification->toSms($notifiable);
        if (! is_array($smsData) || empty($smsData['template'])) {
            return;
        }

        // Determine recipient phone:
        // 1. $notifiable->verified_phone
        // 2. $notification->order->address_recipient_phone
        $recipient = $notifiable->verified_phone ?? null;

        if (! $recipient && isset($notification->order) && $notification->order instanceof Order) {
            $recipient = $notification->order->address_recipient_phone ?? null;
        }

        if (! $recipient && isset($smsData['recipient'])) {
            $recipient = $smsData['recipient'];
        }

        if (! $recipient || ! PhoneNumber::isValid((string) $recipient)) {
            // Quietly skip if no valid phone number is found
            return;
        }

        $template = (string) $smsData['template'];
        $params = (array) ($smsData['params'] ?? []);
        $purpose = (string) ($smsData['purpose'] ?? 'transactional');
        $options = array_merge([
            'user_id' => $notifiable->id ?? null,
            'dedupe_key' => $smsData['dedupe_key'] ?? null,
        ], (array) ($smsData['options'] ?? []));

        $this->smsSender->dispatch(
            purpose: $purpose,
            recipient: (string) $recipient,
            template: $template,
            params: $params,
            options: $options
        );
    }
}
