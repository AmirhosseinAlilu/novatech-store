<?php

namespace App\Notifications\Returns;

final class ReturnReceivedNotification extends ReturnNotification
{
    protected function dedupeKey(): string
    {
        return 'return.received:'.$this->returnRequest->id;
    }

    protected function title(): string
    {
        return 'Return Package Received';
    }

    protected function body(): string
    {
        return 'Your return package #'.$this->returnRequest->number.' has been received at our warehouse and is queued for inspection.';
    }

    /**
     * @return array<string, mixed>
     */
    public function toSms(object $notifiable): array
    {
        return [
            'template' => 'return_received',
            'params' => [
                'return_number' => $this->returnRequest->number,
            ],
            'dedupe_key' => 'sms:return.received:'.$this->returnRequest->id,
            'purpose' => 'transactional',
        ];
    }
}
