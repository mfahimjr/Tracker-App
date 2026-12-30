<?php

namespace App\Support\Geocoding;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * OpenStreetMap Nominatim (tracker-2-phase4-integrations, requirement 1.4). Its usage policy asks for an
 * identifying User-Agent with a contact and at most one request per second; jobs apply the rate limit.
 */
class NominatimGeocoder implements Geocoder
{
    public function name(): string
    {
        return 'nominatim';
    }

    public function reverse(float $lat, float $lng): ?GeocodeResult
    {
        $data = $this->get('/reverse', ['lat' => $lat, 'lon' => $lng, 'format' => 'jsonv2', 'zoom' => 18, 'addressdetails' => 1]);
        if (! is_array($data) || isset($data['error']) || ! isset($data['display_name'])) {
            return null;
        }

        return $this->result($data, $lat, $lng);
    }

    public function forward(string $address): ?GeocodeResult
    {
        $data = $this->get('/search', ['q' => $address, 'format' => 'jsonv2', 'addressdetails' => 1, 'limit' => 1, 'countrycodes' => 'my']);
        $first = is_array($data) ? ($data[0] ?? null) : null;
        if (! is_array($first) || ! isset($first['lat'], $first['lon'])) {
            return null;
        }

        return $this->result($first, (float) $first['lat'], (float) $first['lon']);
    }

    /** @param  array<string, mixed>  $data */
    private function result(array $data, float $lat, float $lng): GeocodeResult
    {
        $a = (array) ($data['address'] ?? []);
        $district = $a['county'] ?? $a['city_district'] ?? $a['district'] ?? $a['city'] ?? $a['town'] ?? null;

        return GeocodeResult::make((string) $data['display_name'], $a['state'] ?? $a['city'] ?? null, $district, $a['country'] ?? null, 'nominatim', $lat, $lng);
    }

    /** @param  array<string, mixed>  $query */
    private function get(string $path, array $query): mixed
    {
        try {
            $response = $this->client()->get($path, $query);
        } catch (ConnectionException) {
            throw new GeocodingFailed('Geocoding provider unreachable or timed out.');
        }
        if (! $response->successful()) {
            throw new GeocodingFailed('Geocoding provider returned HTTP '.$response->status().'.');
        }

        return $response->json();
    }

    private function client(): PendingRequest
    {
        $base = rtrim((string) (config('services.geocoding.base_url') ?: 'https://nominatim.openstreetmap.org'), '/');

        return Http::baseUrl($base)->timeout((int) config('services.geocoding.timeout'))->acceptJson()
            ->withHeaders(['User-Agent' => 'PepperLabsTracker/2.0 ('.config('services.geocoding.contact').')', 'Accept-Language' => 'en']);
    }
}
