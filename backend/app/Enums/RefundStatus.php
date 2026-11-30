<?php

namespace App\Enums;

enum RefundStatus: string
{
    case Pending = 'pending';
    case ManualPending = 'manual_pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Queued for payment gateway',
            self::ManualPending => 'Awaiting manual store refund',
            self::Succeeded => 'Succeeded and paid',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
        };
    }
}
