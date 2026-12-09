<?php

namespace App\Enums;

enum SubscriptionCycle: string
{
    case Monthly = 'Monthly';
    case Quarterly = 'Quarterly';
    case Yearly = 'Yearly';

    public function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
            self::Quarterly => 3,
            self::Yearly => 12,
        };
    }
}
