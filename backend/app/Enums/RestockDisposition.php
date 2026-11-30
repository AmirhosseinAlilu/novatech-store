<?php

namespace App\Enums;

enum RestockDisposition: string
{
    case Restock = 'restock';
    case WriteOff = 'write_off';

    public function label(): string
    {
        return match ($this) {
            self::Restock => 'Return to inventory (resellable)',
            self::WriteOff => 'Write off / remove from stock (damaged)',
        };
    }
}
