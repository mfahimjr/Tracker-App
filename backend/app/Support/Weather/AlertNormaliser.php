<?php

namespace App\Support\Weather;

use App\Models\Alert;
use App\Support\MalaysianStates;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Maps source fields to an alerts row (tracker-2-phase4-integrations, requirements 3.2 and 3.5). Text becomes
 * plain: tags stripped, entities decoded, control characters removed, at most 2,000 characters (Property 6).
 */
final class AlertNormaliser
{
    public const MAX_TEXT = 2000;

    public static function text(?string $value, int $max = self::MAX_TEXT): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // A second pass removes markup that only appeared after decoding (for example &lt;script&gt;).
        $text = strip_tags($text);
        $text = preg_replace('/[^\P{C}\n]+/u', ' ', $text) ?? '';
        $text = trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/\n{3,}/", "\n\n", $text) ?? $text) ?? $text);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /**
     * MET Malaysia wording to a severity. Third category or red is danger, second category or orange is a
     * warning, first category, yellow or advisories are a watch; anything else called a warning is a warning.
     */
    public static function severity(string $text): string
    {
        $t = mb_strtolower($text);

        return match (true) {
            (bool) preg_match('/third category|kategori ketiga|\bred\b|merah|danger|bahaya/u', $t) => 'danger',
            (bool) preg_match('/second category|kategori kedua|orange|jingga|severe|buruk/u', $t) => 'warning',
            (bool) preg_match('/first category|kategori pertama|yellow|kuning|advisory|waspada|nasihat/u', $t) => 'watch',
            (bool) preg_match('/warning|amaran/u', $t) => 'warning',
            default => 'info',
        };
    }

    public static function time(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            // Source times without an offset are Malaysian time.
            return CarbonImmutable::parse($value, config('app.display_timezone'))->utc()->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  list<string>  $areas
     * @return array<string, mixed>
     */
    public static function item(string $externalId, string $type, string $severity, string $title, ?string $body, array $areas, ?string $issued, ?string $expires, ?string $url): array
    {
        return [
            'external_id' => mb_substr($externalId, 0, 191),
            'type' => $type,
            'severity' => in_array($severity, Alert::SEVERITIES, true) ? $severity : 'info',
            'title' => (string) self::text($title, 300),
            'body' => self::text($body),
            'areas' => array_values(array_unique(array_filter(array_map([MalaysianStates::class, 'normalise'], $areas)))),
            'issued_at' => $issued,
            'expires_at' => $expires,
            'source_url' => $url !== null && str_starts_with($url, 'https://') ? mb_substr($url, 0, 500) : null,
        ];
    }
}
