<?php

namespace App\Enums;

enum AnnouncementStatus: string
{
    case Pending = 'Pending';
    case Approved = 'Approved';
    case Rejected = 'Rejected';
}
