<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Spec 10.1: Reminder_Dispatcher every minute. Spec 14.1: Deadline_Check every hour.
Schedule::command('reminders:dispatch')->everyMinute()->withoutOverlapping();
Schedule::command('notifications:deadlines')->hourly()->withoutOverlapping();

// tracker-2-phase4-directories, 10.4: trash older than the retention period, 02:00 Malaysian time.
Schedule::command('directories:purge')->dailyAt('02:00')->timezone(config('app.display_timezone'))->withoutOverlapping();
// Phase 3: exchange rates once a day after BNM's noon session, Malaysian time.
Schedule::command('rates:sync')->dailyAt('12:30')->timezone(config('app.display_timezone'))->withoutOverlapping();
// tracker-2-phase4-ai, 5.5: Assistant conversations past 90 days and stale suggestions, 02:30 Malaysian time.
Schedule::command('ai:prune')->dailyAt('02:30')->timezone(config('app.display_timezone'))->withoutOverlapping();
// tracker-2-phase4-integrations 2.6: clock-ins without an address from the last 30 days, nightly.
Schedule::command('attendance:geocode-missing')->dailyAt('03:00')->timezone(config('app.display_timezone'))->withoutOverlapping();
// tracker-2-phase4-integrations 3.2: weather warnings every 30 minutes, flood notices every 15.
Schedule::command('alerts:fetch weather')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('alerts:fetch flood')->everyFifteenMinutes()->withoutOverlapping();
