<?php

namespace App\Enums;

enum LocationVerification: string
{
    case Verified = 'Verified';
    case Outside = 'Outside configured area';
    case LowAccuracy = 'Low GPS accuracy';
    case Unavailable = 'Location unavailable';
    case ManualReview = 'Manual review required';
}
