<?php

namespace App\Enums;

enum InspectionResult: string
{
    case Accepted = 'accepted';
    case Partial = 'partial';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Accepted => 'Fully Approved',
            self::Partial => 'Partially Approved',
            self::Rejected => 'Rejected',
        };
    }
}
