<?php

namespace App\Support\Geocoding;

/**
 * Offline sample places (tracker-2-phase4-integrations, requirement 1.3). No network call; every result is
 * labelled "Demo address". Coordinates within 50 km of a sample take its district and state.
 */
class DemoGeocoder implements Geocoder
{
    /** name, district, state, lat, lng */
    private const PLACES = [
        ['KLCC', 'Kuala Lumpur', 'W.P. Kuala Lumpur', 3.1579, 101.7116],
        ['Bangsar South', 'Kuala Lumpur', 'W.P. Kuala Lumpur', 3.1110, 101.6650],
        ['Petaling Jaya', 'Petaling', 'Selangor', 3.1073, 101.6067],
        ['Shah Alam', 'Petaling', 'Selangor', 3.0733, 101.5185],
        ['Cyberjaya', 'Sepang', 'Selangor', 2.9213, 101.6559],
        ['Putrajaya', 'Putrajaya', 'W.P. Putrajaya', 2.9264, 101.6964],
        ['George Town', 'Timur Laut', 'Pulau Pinang', 5.4141, 100.3288],
        ['Johor Bahru', 'Johor Bahru', 'Johor', 1.4927, 103.7414],
        ['Ipoh', 'Kinta', 'Perak', 4.5975, 101.0901],
        ['Kuantan', 'Kuantan', 'Pahang', 3.8077, 103.3260],
        ['Kota Bharu', 'Kota Bharu', 'Kelantan', 6.1254, 102.2381],
        ['Kuala Terengganu', 'Kuala Terengganu', 'Terengganu', 5.3302, 103.1408],
        ['Melaka City', 'Melaka Tengah', 'Melaka', 2.1896, 102.2501],
        ['Seremban', 'Seremban', 'Negeri Sembilan', 2.7259, 101.9378],
        ['Alor Setar', 'Kota Setar', 'Kedah', 6.1248, 100.3678],
        ['Kangar', 'Perlis', 'Perlis', 6.4414, 100.1986],
        ['Kota Kinabalu', 'Kota Kinabalu', 'Sabah', 5.9804, 116.0735],
        ['Kuching', 'Kuching', 'Sarawak', 1.5535, 110.3593],
    ];

    public function name(): string
    {
        return 'demo';
    }

    public function reverse(float $lat, float $lng): ?GeocodeResult
    {
        $best = null;
        $bestKm = 50.0;
        foreach (self::PLACES as $p) {
            $km = $this->km($lat, $lng, $p[3], $p[4]);
            if ($km <= $bestKm) {
                [$best, $bestKm] = [$p, $km];
            }
        }
        if ($best === null) {
            return GeocodeResult::make('Demo address, Malaysia', null, null, 'Malaysia', 'demo', $lat, $lng);
        }

        return GeocodeResult::make("Demo address near {$best[0]}, {$best[2]}", $best[2], $best[1], 'Malaysia', 'demo', $lat, $lng);
    }

    public function forward(string $address): ?GeocodeResult
    {
        $needle = mb_strtolower($address);
        foreach (self::PLACES as $p) {
            if (str_contains($needle, mb_strtolower($p[0])) || str_contains($needle, mb_strtolower($p[1]))) {
                return GeocodeResult::make("Demo address near {$p[0]}, {$p[2]}", $p[2], $p[1], 'Malaysia', 'demo', $p[3], $p[4]);
            }
        }

        return null;
    }

    private function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
