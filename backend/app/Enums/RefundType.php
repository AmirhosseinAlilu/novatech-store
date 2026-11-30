<?php

namespace App\Enums;

enum RefundType: string
{
    case Full = 'full';
    case Return = 'return';
    case Goodwill = 'goodwill';

    public function label(): string
    {
        return match ($this) {
            self::Full => 'Full Refund',
            self::Return => 'Item Return',
            self::Goodwill => 'Goodwill Credit',
        };
    }
}
