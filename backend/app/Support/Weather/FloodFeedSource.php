<?php

namespace App\Support\Weather;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * A configured flood feed (tracker-2-phase4-integrations, requirement 3.1). data.gov.my has no flood endpoint
 * and no licensed public JPS feed is known, so this reads a JSON list from FLOOD_BASE_URL with the fields
 * `id`, `title`, `body`, `severity` (info, watch, warning, danger), `states`, `issued_at`, `expires_at` and
 * `url`. Without FLOOD_BASE_URL the app stays on demo flood notices.
 */
class FloodFeedSource implements AlertSource
{
    public function name(): string
    {
        return 'flood-feed';
    }

    public function demo(): bool
    {
        return false;
    }

    public function fetch(): array
    {
        try {
            $response = Http::timeout((int) config('services.flood.timeout'))->acceptJson()->get((string) config('services.flood.base_url'));
        } catch (ConnectionException) {
            throw new AlertFetchFailed('Flood feed unreachable or timed out.');
        }
        $data = $response->json();
        $rows = is_array($data) && array_is_list($data) ? $data : (is_array($data['data'] ?? null) ? $data['data'] : null);
        if (! $response->successful() || $rows === null) {
            throw new AlertFetchFailed('Flood feed returned HTTP '.$response->status().' or an unexpected format.');
        }

        return array_values(array_filter(array_map(fn ($r) => is_array($r) && isset($r['id'], $r['title']) ? AlertNormaliser::item(
            (string) $r['id'], 'flood', (string) ($r['severity'] ?? 'info'), (string) $r['title'], isset($r['body']) ? (string) $r['body'] : null,
            array_map('strval', (array) ($r['states'] ?? [])), AlertNormaliser::time($r['issued_at'] ?? null), AlertNormaliser::time($r['expires_at'] ?? null),
            isset($r['url']) ? (string) $r['url'] : null,
        ) : null, $rows)));
    }
}
