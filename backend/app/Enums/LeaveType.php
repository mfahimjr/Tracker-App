<?php

namespace App\Enums;

enum LeaveType: string
{
    case Annual = 'Annual';
    case Medical = 'Medical';
    case Unpaid = 'Unpaid';
    case Replacement = 'Replacement';
}
