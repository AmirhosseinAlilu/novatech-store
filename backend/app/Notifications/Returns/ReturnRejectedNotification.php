<?php

namespace App\Notifications\Returns;

use App\Models\Returns\ReturnRequest;

final class ReturnRejectedNotification extends ReturnNotification
{
    public function __construct(
        ReturnRequest $returnRequest,
        public readonly ?string $reason = null,
    ) {
        parent::__construct($returnRequest);
    }

    protected function dedupeKey(): string
    {
        return 'return.rejected:'.$this->returnRequest->id;
    }

    protected function title(): string
    {
        return 'Return Request Rejected';
    }

    protected function body(): string
    {
        $text = 'Your return request #'.$this->returnRequest->number.' could not be accepted under our return policy.';
        if ($this->reason) {
            $text .= ' Reason: '.$this->reason;
        }

        return $text;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSms(object $notifiable): array
    {
        return [
            'template' => 'return_rejected',
            'params' => [
                'return_number' => $this->returnRequest->number,
            ],
            'dedupe_key' => 'sms:return.rejected:'.$this->returnRequest->id,
            'purpose' => 'transactional',
        ];
    }
}
