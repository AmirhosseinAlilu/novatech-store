<?php

namespace App\Notifications\Returns;

final class ReturnClosedNotification extends ReturnNotification
{
    protected function dedupeKey(): string
    {
        return 'return.closed:'.$this->returnRequest->id;
    }

    protected function title(): string
    {
        return 'Return Request Closed';
    }

    protected function body(): string
    {
        return 'Your return request #'.$this->returnRequest->number.' has been closed.';
    }

    /**
     * @return array<string, mixed>
     */
    public function toSms(object $notifiable): array
    {
        return [
            'template' => 'return_closed',
            'params' => [
                'return_number' => $this->returnRequest->number,
            ],
            'dedupe_key' => 'sms:return.closed:'.$this->returnRequest->id,
            'purpose' => 'transactional',
        ];
    }
}
