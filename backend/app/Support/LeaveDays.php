<?php

namespace App\Support;

use App\Enums\LeavePeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Working days a leave request uses. Weekends are not counted; AM and PM are half a day. */
class LeaveDays
{
    public static function count(CarbonInterface|string $start, CarbonInterface|string $end, LeavePeriod $period): float
    {
        $from = CarbonImmutable::parse($start)->startOfDay();
        $to = CarbonImmutable::parse($end)->startOfDay();

        if ($period !== LeavePeriod::Full) {
            return $from->isWeekend() ? 0.0 : 0.5;
        }

        $days = 0;
        for ($d = $from; $d->lessThanOrEqualTo($to); $d = $d->addDay()) {
            if (! $d->isWeekend()) {
                $days++;
            }
        }

        return (float) $days;
    }
}
