<?php

namespace App\Support\Geocoding;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Google Geocoding API with a key (tracker-2-phase4-integrations, requirement 1). The key is never logged. */
class GoogleGeocoder implements Geocoder
{
    public function name(): string
    {
        return 'google';
    }

    public function reverse(float $lat, float $lng): ?GeocodeResult
    {
        return $this->first($this->get(['latlng' => $lat.','.$lng]));
    }

    public function forward(string $address): ?GeocodeResult
    {
        return $this->first($this->get(['address' => $address, 'components' => 'country:MY']));
    }

    /** @param  array<string, mixed>  $data */
    private function first(array $data): ?GeocodeResult
    {
        $first = $data['results'][0] ?? null;
        if (($data['status'] ?? '') !== 'OK' || ! is_array($first)) {
            return null;
        }
        $part = function (string $type) use ($first): ?string {
            foreach ((array) ($first['address_components'] ?? []) as $c) {
                if (in_array($type, (array) ($c['types'] ?? []), true)) {
                    return $c['long_name'] ?? null;
                }
            }

            return null;
        };
        $loc = $first['geometry']['location'] ?? [];

        return GeocodeResult::make((string) ($first['formatted_address'] ?? ''), $part('administrative_area_level_1'),
            $part('administrative_area_level_2') ?? $part('locality'), $part('country'), 'google',
            isset($loc['lat']) ? (float) $loc['lat'] : null, isset($loc['lng']) ? (float) $loc['lng'] : null);
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function get(array $query): array
    {
        $base = rtrim((string) (config('services.geocoding.base_url') ?: 'https://maps.googleapis.com/maps/api/geocode'), '/');
        try {
            $response = Http::timeout((int) config('services.geocoding.timeout'))->acceptJson()
                ->get($base.'/json', $query + ['key' => (string) config('services.geocoding.key')]);
        } catch (ConnectionException) {
            throw new GeocodingFailed('Geocoding provider unreachable or timed out.');
        }
        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            throw new GeocodingFailed('Geocoding provider returned HTTP '.$response->status().'.');
        }
        if (in_array($data['status'] ?? '', ['OVER_QUERY_LIMIT', 'REQUEST_DENIED', 'UNKNOWN_ERROR', 'INVALID_REQUEST'], true)) {
            throw new GeocodingFailed('Geocoding provider refused the request ('.$data['status'].').');
        }

        return $data;
    }
}
