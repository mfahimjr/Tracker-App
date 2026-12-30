<?php

namespace App\Enums;

enum LeaveAction: string
{
    case Submitted = 'Submitted';
    case Updated = 'Updated';
    case Approved = 'Approved';
    case Rejected = 'Rejected';
    case Cancelled = 'Cancelled';
    case ClarificationRequested = 'Clarification requested';
}
