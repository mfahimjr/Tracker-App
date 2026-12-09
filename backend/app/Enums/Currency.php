<?php

namespace App\Enums;

// Master prompt section 14. Keep in sync with CURRENCIES in frontend/src/lib/constants.ts.
enum Currency: string
{
    case MYR = 'MYR';
    case USD = 'USD';
    case SGD = 'SGD';
    case EUR = 'EUR';
    case GBP = 'GBP';
    case AUD = 'AUD';
}
