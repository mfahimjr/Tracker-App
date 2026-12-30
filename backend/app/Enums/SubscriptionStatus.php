<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Active = 'Active';
    case Paused = 'Paused';
    case Cancelled = 'Cancelled';
}
