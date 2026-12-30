<?php

namespace App\Support\Geocoding;

/**
 * tracker-2-phase4-integrations, requirement 1. Only coordinates or an address string are ever sent; never
 * names or other personal data (requirement 1.5).
 */
interface Geocoder
{
    /** Provider label stored with each result, such as "demo" or "nominatim". */
    public function name(): string;

    /** @throws GeocodingFailed */
    public function reverse(float $lat, float $lng): ?GeocodeResult;

    /** @throws GeocodingFailed */
    public function forward(string $address): ?GeocodeResult;
}
