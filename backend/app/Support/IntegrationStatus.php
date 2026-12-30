<?php

namespace App\Support;

use App\Models\IntegrationRun;
use App\Support\Ai\AiManager;
use App\Support\Geocoding\GeocoderManager;
use App\Support\Gmail\GmailManager;
use App\Support\Weather\WeatherService;

/**
 * One entry per integration: mode, whether it is configured, why not, and the last success and failure
 * (tracker-2-phase4-integrations, requirement 8.2). Read by the Phase 5 integrations page. Never secrets.
 */
class IntegrationStatus
{
    public static function record(string $name, bool $ok, ?string $error = null): void
    {
        IntegrationRun::create(['name' => $name, 'outcome' => $ok ? 'success' : 'failure', 'error' => $error === null ? null : mb_substr($error, 0, 200)]);
    }

    /**
     * @return list<array{name: string, mode: string, configured: bool, reason: ?string, last_success_at: ?string, last_failure_at: ?string, last_error: ?string}>
     */
    public function all(): array
    {
        $entries = [
            'geocoding' => app(GeocoderManager::class)->status(),
            'weather' => app(WeatherService::class)->status('weather'),
            'flood' => app(WeatherService::class)->status('flood'),
            'gmail' => app(GmailManager::class)->status(),
            'ai' => (fn (array $s) => ['mode' => $s['mode'], 'configured' => $s['configured'], 'reason' => $s['reason']])(app(AiManager::class)->status()),
        ];

        $out = [];
        foreach ($entries as $name => $status) {
            $success = IntegrationRun::query()->where('name', $name)->where('outcome', 'success')->latest('id')->first();
            $failure = IntegrationRun::query()->where('name', $name)->where('outcome', 'failure')->latest('id')->first();
            $out[] = [
                'name' => $name,
                'mode' => $status['mode'],
                'configured' => $status['configured'],
                'reason' => $status['reason'],
                'last_success_at' => $success?->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
                'last_failure_at' => $failure?->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
                'last_error' => $failure?->error,
            ];
        }

        return $out;
    }

    /**
     * The shared rule (requirements 1.2 and 3.1): live only when asked for and every required setting is present.
     *
     * @param  array<string, mixed>  $required  setting label to value
     * @return array{mode: string, configured: bool, reason: ?string}
     */
    public static function resolve(string $wanted, string $fallback, array $required, string $label): array
    {
        if ($wanted !== 'live') {
            return ['mode' => $fallback, 'configured' => false, 'reason' => null];
        }
        $missing = array_keys(array_filter($required, fn ($v) => blank($v)));
        if ($missing !== []) {
            return ['mode' => $fallback, 'configured' => false, 'reason' => "{$label} is set to live but ".implode(', ', $missing).' is not set. Running in '.$fallback.' mode.'];
        }

        return ['mode' => 'live', 'configured' => true, 'reason' => null];
    }
}
