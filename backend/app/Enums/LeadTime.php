<?php

namespace App\Enums;

// Minutes before Remind_At. Keep in sync with LEAD_TIMES in frontend/src/lib/constants.ts.
enum LeadTime: int
{
    case AtDueTime = 0;
    case OneHourBefore = 60;
    case OneDayBefore = 1440;
}
