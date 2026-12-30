<?php

namespace App\Support\Geocoding;

use App\Support\IntegrationStatus;
use Illuminate\Support\Facades\Cache;

/**
 * Picks the geocoder from configuration, falling back to demo when live is incomplete (requirements 1.1 and
 * 1.2), and caches results for 30 days on coordinates rounded to 4 decimal places (requirement 1.4).
 */
class GeocoderManager
{
    /**
     * @return array{mode: string, configured: bool, reason: ?string}
     */
    public function status(): array
    {
        $provider = (string) config('services.geocoding.provider');
        $required = $provider === 'google'
            ? ['GEOCODING_KEY' => config('services.geocoding.key')]
            : ['GEOCODING_CONTACT_EMAIL' => config('services.geocoding.contact')];
        if (! in_array($provider, ['nominatim', 'google'], true)) {
            $required = ['a supported GEOCODING_PROVIDER (nominatim or google)' => null];
        }

        return IntegrationStatus::resolve((string) config('services.geocoding.mode'), 'demo', $required, 'GEOCODING_MODE');
    }

    public function geocoder(): Geocoder
    {
        if ($this->status()['mode'] !== 'live') {
            return app(DemoGeocoder::class);
        }

        return config('services.geocoding.provider') === 'google' ? app(GoogleGeocoder::class) : app(NominatimGeocoder::class);
    }

    /** @throws GeocodingFailed */
    public function reverse(float $lat, float $lng): ?GeocodeResult
    {
        $geocoder = $this->geocoder();
        $key = sprintf('geocode:%s:%.4f,%.4f', $geocoder->name(), $lat, $lng);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return GeocodeResult::fromArray($cached);
        }
        $result = $this->run($geocoder, fn () => $geocoder->reverse(round($lat, 6), round($lng, 6)));
        if ($result !== null) {
            Cache::put($key, $result->toArray(), now()->addDays((int) config('services.geocoding.cache_days')));
        }

        return $result;
    }

    /** @throws GeocodingFailed */
    public function forward(string $address): ?GeocodeResult
    {
        $geocoder = $this->geocoder();

        return $this->run($geocoder, fn () => $geocoder->forward(mb_substr(trim($address), 0, 300)));
    }

    private function run(Geocoder $geocoder, callable $call): ?GeocodeResult
    {
        try {
            $result = $call();
        } catch (GeocodingFailed $e) {
            if ($geocoder->name() !== 'demo') {
                IntegrationStatus::record('geocoding', false, $e->getMessage());
            }
            throw $e;
        }
        if ($geocoder->name() !== 'demo') {
            IntegrationStatus::record('geocoding', true);
        }

        return $result;
    }
}
