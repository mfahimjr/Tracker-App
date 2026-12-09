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

// Phase 3: exchange rates once a day after BNM's noon session, Malaysian time.
Schedule::command('rates:sync')->dailyAt('12:30')->timezone(config('app.display_timezone'))->withoutOverlapping();
