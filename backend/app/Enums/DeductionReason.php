<?php

namespace App\Enums;

enum DeductionReason: string
{
    case MissingAccessories = 'missing_accessories';
    case DamagedPackaging = 'damaged_packaging';
    case SignsOfWear = 'signs_of_wear';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::MissingAccessories => 'Missing items or accessories',
            self::DamagedPackaging => 'Damaged or compromised original packaging',
            self::SignsOfWear => 'Signs of use or scratches',
            self::Other => 'Other',
        };
    }
}
