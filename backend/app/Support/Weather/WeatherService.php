<?php

namespace App\Support\Weather;

use App\Models\Alert;
use App\Models\IntegrationRun;
use App\Support\IntegrationStatus;
use Illuminate\Support\Facades\DB;

/**
 * Fetches weather and flood alerts and stores them (tracker-2-phase4-integrations, requirements 3.1 to 3.4).
 * Upserts by source and external id, marks alerts the feed no longer lists (or past expiry) as expired, and
 * keeps everything as it was when a fetch fails. New warning or danger alerts are passed to the matcher.
 */
class WeatherService
{
    public function __construct(private readonly AlertMatcher $matcher) {}

    /**
     * @return array{mode: string, configured: bool, reason: ?string}
     */
    public function status(string $type): array
    {
        return $type === 'flood'
            ? IntegrationStatus::resolve((string) config('services.flood.mode'), 'demo', ['FLOOD_BASE_URL' => config('services.flood.base_url')], 'FLOOD_MODE')
            : IntegrationStatus::resolve((string) config('services.weather.mode'), 'demo', ['WEATHER_BASE_URL' => config('services.weather.base_url')], 'WEATHER_MODE');
    }

    public function source(string $type): AlertSource
    {
        if ($this->status($type)['mode'] !== 'live') {
            return new DemoAlertSource($type);
        }

        return $type === 'flood' ? app(FloodFeedSource::class) : app(MetWarningSource::class);
    }

    /**
     * @return array{ok: bool, created: int, updated: int, expired: int, error: ?string}
     */
    public function fetch(string $type): array
    {
        $source = $this->source($type);
        try {
            $items = $source->fetch();
        } catch (AlertFetchFailed $e) {
            IntegrationStatus::record($type, false, $e->getMessage());

            return ['ok' => false, 'created' => 0, 'updated' => 0, 'expired' => 0, 'error' => $e->getMessage()];
        }

        $notify = [];
        $counts = DB::transaction(function () use ($items, $source, $type, &$notify) {
            $created = 0;
            $updated = 0;
            $seen = [];
            foreach ($items as $item) {
                $alert = Alert::query()->firstOrNew(['source' => $source->name(), 'external_id' => $item['external_id']]);
                $before = $alert->exists ? $alert->severity : null;
                $alert->fill(collect($item)->except('external_id')->all() + ['demo' => $source->demo(), 'expired_at' => null]);
                if (! $alert->exists) {
                    $created++;
                } elseif ($alert->isDirty()) {
                    $updated++;
                }
                $alert->save();
                $seen[] = $alert->id;
                // New, or raised to warning or danger since the last fetch (requirement 4.3).
                $serious = in_array($alert->severity, ['warning', 'danger'], true);
                if ($serious && ($before === null || ! in_array($before, ['warning', 'danger'], true))) {
                    $notify[] = $alert;
                }
            }
            // Anything of this type the feed no longer lists, from any source, or past its expiry.
            $expired = Alert::query()->where('type', $type)->whereNull('expired_at')
                ->where(fn ($q) => $q->whereNotIn('id', $seen ?: [0])->orWhere('expires_at', '<=', now()))
                ->update(['expired_at' => now()]);

            return compact('created', 'updated', 'expired');
        });

        IntegrationStatus::record($type, true);
        foreach ($notify as $alert) {
            if ($alert->refresh()->isActive()) {
                $this->matcher->notify($alert);
            }
        }

        return ['ok' => true] + $counts + ['error' => null];
    }

    /** When each feed last fetched successfully, shown as "Last updated" (requirement 3.4). */
    public function lastUpdated(string $type): ?string
    {
        return IntegrationRun::query()->where('name', $type)->where('outcome', 'success')->latest('id')->first()?->created_at?->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
