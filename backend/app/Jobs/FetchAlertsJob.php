<?php

namespace App\Jobs;

use App\Support\Weather\WeatherService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A Manager's "Refresh now" (tracker-2-phase4-integrations, requirement 5.4), run off the request. */
class FetchAlertsJob implements ShouldQueue
{
    use Queueable;

    public function handle(WeatherService $weather): void
    {
        $weather->fetch('weather');
        $weather->fetch('flood');
    }
}
