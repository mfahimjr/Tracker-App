<?php

namespace App\Support;

/**
 * Coordinates written into a Google Maps link (tracker-2-phase4-integrations, requirement 2.3): `@lat,lng`,
 * `?q=lat,lng` (also `query=` and `ll=`) and `/place/.../@lat,lng`. Shortened links are never resolved, so
 * they return null like every other form without coordinates.
 */
final class MapsLink
{
    /** @return array{0: float, 1: float}|null */
    public static function coordinates(?string $link): ?array
    {
        if ($link === null || $link === '') {
            return null;
        }
        $decoded = rawurldecode($link);
        $number = '(-?\d{1,2}(?:\.\d+)?)';
        $lngNumber = '(-?\d{1,3}(?:\.\d+)?)';
        $patterns = [
            "/@{$number},\s*{$lngNumber}/",
            "/[?&](?:q|query|ll|destination)={$number},\s*{$lngNumber}(?:[&#]|$)/",
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $decoded, $m)) {
                $lat = (float) $m[1];
                $lng = (float) $m[2];
                if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                    return [$lat, $lng];
                }
            }
        }

        return null;
    }
}
