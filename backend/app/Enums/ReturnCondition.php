<?php

namespace App\Enums;

enum ReturnCondition: string
{
    case Unopened = 'unopened';
    case OpenedUnused = 'opened_unused';
    case Used = 'used';
    case Damaged = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::Unopened => 'Sealed / Unopened',
            self::OpenedUnused => 'Opened, unused',
            self::Used => 'Used',
            self::Damaged => 'Damaged / Defective',
        };
    }
}
