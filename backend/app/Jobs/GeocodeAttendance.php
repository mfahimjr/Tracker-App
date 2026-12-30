<?php

namespace App\Jobs;

use App\Models\AttendanceRecord;
use App\Support\Geocoding\GeocoderManager;
use App\Support\Geocoding\GeocodingFailed;
use App\Support\IntegrationStatus;
use App\Support\MapsLink;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Throwable;

/**
 * A readable address for a clock-in (tracker-2-phase4-integrations, requirements 1.6, 2.1 to 2.3). Queued after
 * the clock-in commits, so it never delays or fails it. Provider failures are recorded and retried with
 * backoff, never thrown, and the record keeps its core fields either way (Property 1).
 */
class GeocodeAttendance implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $recordId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    /** Live providers allow about one request a second (Nominatim policy). Demo needs no limit. */
    public function middleware(): array
    {
        return app(GeocoderManager::class)->status()['mode'] === 'live' ? [new RateLimited('geocoding')] : [];
    }

    public function handle(GeocoderManager $geocoder): void
    {
        $record = AttendanceRecord::query()->find($this->recordId);
        if ($record === null) {
            return;
        }
        $coords = $record->latitude !== null && $record->longitude !== null
            ? [$record->latitude, $record->longitude]
            : MapsLink::coordinates($record->map_link);
        if ($coords === null) {
            return;
        }

        try {
            $result = $geocoder->reverse($coords[0], $coords[1]);
        } catch (GeocodingFailed) {
            $this->retryLater();

            return;
        } catch (Throwable $e) {
            report($e);
            IntegrationStatus::record('geocoding', false, 'Unexpected error while geocoding.');
            $this->retryLater();

            return;
        }
        if ($result === null) {
            return;
        }

        // Only the address columns change; the verification result never depends on them (requirement 2.8).
        $record->forceFill([
            'address' => $result->address,
            'state' => $result->state,
            'district' => $result->district,
            'geocoded_at' => now(),
            'geocode_source' => $result->source,
        ])->saveQuietly();
    }

    private function retryLater(): void
    {
        if ($this->attempts() < $this->tries) {
            $this->release($this->backoff()[$this->attempts() - 1] ?? 300);
        }
    }
}
