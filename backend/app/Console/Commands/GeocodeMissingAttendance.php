<?php

namespace App\Console\Commands;

use App\Jobs\GeocodeAttendance;
use App\Models\AttendanceRecord;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('attendance:geocode-missing {--days=30 : How far back to look}')]
#[Description('Queue geocoding for clock-ins from the last 30 days that have a location but no address')]
class GeocodeMissingAttendance extends Command
{
    /** tracker-2-phase4-integrations, requirement 2.6. Jobs are rate limited in live mode. */
    public function handle(): int
    {
        $queued = 0;
        AttendanceRecord::query()->whereNull('address')
            ->where('clock_in_at', '>=', now()->subDays((int) $this->option('days')))
            ->where(fn ($q) => $q->whereNotNull('latitude')->orWhereNotNull('map_link'))
            ->select('id')->chunkById(200, function ($records) use (&$queued) {
                foreach ($records as $record) {
                    GeocodeAttendance::dispatch($record->id);
                    $queued++;
                }
            });
        $this->info("Queued {$queued} clock-in(s) for geocoding.");

        return self::SUCCESS;
    }
}
