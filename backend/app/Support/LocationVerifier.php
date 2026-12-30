<?php

namespace App\Support;

use App\Enums\LocationVerification;
use App\Enums\WorkPlace;
use App\Models\WorkLocation;

/**
 * Master prompt section 10, Location verification. Straight-line (Haversine) distance from the
 * configured site. A failed check flags the record for human review; it is not a finding of misconduct.
 */
class LocationVerifier
{
    /** Reported GPS accuracy worse than this many metres cannot verify a geofence. */
    public const LOW_ACCURACY_M = 100;

    private const EARTH_RADIUS_M = 6_371_000;

    /** Accepted Google Maps hosts. Matches GOOGLE_MAPS_RE in frontend/src/lib/constants.ts. */
    public const GOOGLE_MAPS_PATTERN = '~^https://(www\.)?(google\.[a-z.]+/maps|maps\.google\.[a-z.]+|maps\.app\.goo\.gl|goo\.gl/maps)~i';

    public static function distanceMetres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }

    /**
     * Coordinates written into a long Google Maps link (?q=, ?query=, ?ll= or /@lat,lng).
     * Short links need a network lookup, so they return null and fall back to manual review.
     *
     * @return array{0: float, 1: float}|null
     */
    public static function coordinatesFromLink(?string $link): ?array
    {
        if ($link === null || $link === '') {
            return null;
        }
        $number = '(-?\d{1,3}(?:\.\d+)?)';
        if (preg_match("~(?:[?&](?:q|query|ll)=|/@)$number,\s*$number~", urldecode($link), $m)) {
            $lat = (float) $m[1];
            $lng = (float) $m[2];
            if (abs($lat) <= 90 && abs($lng) <= 180) {
                return [$lat, $lng];
            }
        }

        return null;
    }

    /**
     * @return array{verification: LocationVerification, distance_m: int|null, work_location_id: int|null}
     */
    public function verify(
        WorkPlace $place,
        ?float $lat,
        ?float $lng,
        ?int $accuracy,
        ?string $mapLink,
        ?WorkLocation $site,
    ): array {
        $result = fn (LocationVerification $v, ?float $distance = null, ?WorkLocation $at = null) => [
            'verification' => $v,
            'distance_m' => $distance === null ? null : (int) round($distance),
            'work_location_id' => $at?->id ?? $site?->id,
        ];

        if ($lat === null || $lng === null) {
            return $result(LocationVerification::Unavailable);
        }
        if ($accuracy !== null && $accuracy > self::LOW_ACCURACY_M) {
            return $result(LocationVerification::LowAccuracy);
        }

        // Home has no configured site, so a usable fix is all that is checked.
        if ($place === WorkPlace::Home) {
            return $result(LocationVerification::Verified);
        }

        if ($site === null && $place === WorkPlace::Office) {
            $site = $this->nearestOffice($lat, $lng);
        }

        if ($site !== null) {
            $distance = self::distanceMetres($lat, $lng, $site->latitude, $site->longitude);

            return $result(
                $distance <= $site->radius_m ? LocationVerification::Verified : LocationVerification::Outside,
                $distance,
                $site,
            );
        }

        // On site without a configured site: compare against the coordinates in the map link.
        $target = self::coordinatesFromLink($mapLink);
        if ($target === null) {
            return $result(LocationVerification::ManualReview);
        }
        $distance = self::distanceMetres($lat, $lng, $target[0], $target[1]);

        return $result(
            $distance <= WorkLocation::DEFAULT_RADIUS_M ? LocationVerification::Verified : LocationVerification::Outside,
            $distance,
        );
    }

    private function nearestOffice(float $lat, float $lng): ?WorkLocation
    {
        return WorkLocation::query()->where('is_office', true)->where('is_active', true)->get()
            ->sortBy(fn (WorkLocation $w) => self::distanceMetres($lat, $lng, $w->latitude, $w->longitude))
            ->first();
    }
}
