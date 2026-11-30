<?php

namespace App\Notifications\Returns;

final class ReturnApprovedNotification extends ReturnNotification
{
    protected function dedupeKey(): string
    {
        return 'return.approved:'.$this->returnRequest->id;
    }

    protected function title(): string
    {
        return 'Return Request Approved';
    }

    protected function body(): string
    {
        return 'Your return request #'.$this->returnRequest->number.' has been approved. Please ship the item(s) back to our warehouse.';
    }

    /**
     * @return array<string, mixed>
     */
    public function toSms(object $notifiable): array
    {
        return [
            'template' => 'return_approved',
            'params' => [
                'return_number' => $this->returnRequest->number,
            ],
            'dedupe_key' => 'sms:return.approved:'.$this->returnRequest->id,
            'purpose' => 'transactional',
        ];
    }
}
