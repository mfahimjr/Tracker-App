<?php

namespace App\Enums;

enum TransactionStatus: string
{
    case Completed = 'Completed';
    case Pending = 'Pending';
    case Failed = 'Failed';
}
