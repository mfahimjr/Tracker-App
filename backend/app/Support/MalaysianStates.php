<?php

namespace App\Support;

/**
 * The states and federal territories of Malaysia, as stored on work locations, users and alert areas
 * (tracker-2-phase4-integrations, requirement 4.1), with the other names providers and warning texts use.
 */
final class MalaysianStates
{
    public const ALL = [
        'Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis', 'Pulau Pinang',
        'Sabah', 'Sarawak', 'Selangor', 'Terengganu', 'W.P. Kuala Lumpur', 'W.P. Labuan', 'W.P. Putrajaya',
    ];

    /** Lower-case alias to the stored name. */
    private const ALIASES = [
        'johore' => 'Johor', 'malacca' => 'Melaka', 'negri sembilan' => 'Negeri Sembilan', 'penang' => 'Pulau Pinang',
        'pinang' => 'Pulau Pinang', 'kuala lumpur' => 'W.P. Kuala Lumpur', 'wilayah persekutuan kuala lumpur' => 'W.P. Kuala Lumpur',
        'federal territory of kuala lumpur' => 'W.P. Kuala Lumpur', 'labuan' => 'W.P. Labuan', 'wilayah persekutuan labuan' => 'W.P. Labuan',
        'putrajaya' => 'W.P. Putrajaya', 'wilayah persekutuan putrajaya' => 'W.P. Putrajaya',
    ];

    /** The stored name for a provider's state text, or null when it is not a Malaysian state. */
    public static function normalise(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }
        $key = mb_strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));
        foreach (self::ALL as $state) {
            if (mb_strtolower($state) === $key) {
                return $state;
            }
        }

        return self::ALIASES[$key] ?? null;
    }

    /**
     * States named anywhere in a text, such as a MET Malaysia warning, which carries no area field.
     *
     * @return list<string>
     */
    public static function mentionedIn(string $text): array
    {
        $lower = mb_strtolower($text);
        $found = [];
        $names = array_merge(array_combine(array_map('mb_strtolower', self::ALL), self::ALL), self::ALIASES);
        // Longer names first, so "Wilayah Persekutuan Kuala Lumpur" is not also counted as a bare word elsewhere.
        uksort($names, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($names as $alias => $state) {
            $plain = str_replace('w.p. ', '', $alias);
            if (preg_match('/\b'.preg_quote($plain, '/').'\b/u', $lower)) {
                $found[$state] = true;
            }
        }

        // In the order of ALL, so the same text always gives the same list.
        return array_values(array_filter(self::ALL, fn (string $state) => isset($found[$state])));
    }
}
