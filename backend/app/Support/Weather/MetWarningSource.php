<?php

namespace App\Support\Weather;

use App\Support\MalaysianStates;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * MET Malaysia warnings from data.gov.my `GET /weather/warning` (no token, 4 requests per minute, CC BY 4.0).
 * Items carry `warning_issue{issued,title_en,title_bm}`, `valid_from`, `valid_to`, `heading_en`, `text_en`
 * and `instruction_en`, but no area field, so states are read from the English and Malay text.
 */
class MetWarningSource implements AlertSource
{
    public function name(): string
    {
        return 'met-datagovmy';
    }

    public function demo(): bool
    {
        return false;
    }

    public function fetch(): array
    {
        $base = rtrim((string) config('services.weather.base_url'), '/');
        try {
            $response = Http::timeout((int) config('services.weather.timeout'))->acceptJson()
                ->withHeaders(['User-Agent' => 'PepperLabsTracker/2.0'])
                ->get($base.'/weather/warning', ['limit' => 50, 'sort' => '-warning_issue__issued']);
        } catch (ConnectionException) {
            throw new AlertFetchFailed('Weather feed unreachable or timed out.');
        }
        if (! $response->successful()) {
            throw new AlertFetchFailed('Weather feed returned HTTP '.$response->status().'.');
        }
        $data = $response->json();
        // A bare list as documented, or a { data: [...] } wrapper.
        $rows = is_array($data) && array_is_list($data) ? $data : (is_array($data['data'] ?? null) ? $data['data'] : null);
        if ($rows === null) {
            throw new AlertFetchFailed('Weather feed returned an unexpected format.');
        }

        $items = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $issue = (array) ($row['warning_issue'] ?? []);
            $title = (string) ($issue['title_en'] ?? $row['heading_en'] ?? '');
            $heading = (string) ($row['heading_en'] ?? '');
            if ($title === '' && $heading === '') {
                continue;
            }
            $body = trim(implode("\n\n", array_filter([$row['text_en'] ?? null, $row['instruction_en'] ?? null])));
            $allText = implode(' ', array_filter([$title, $heading, $body, $row['text_bm'] ?? null]));
            $items[] = AlertNormaliser::item(
                hash('sha256', ($issue['issued'] ?? '').'|'.$title.'|'.$heading),
                'weather',
                AlertNormaliser::severity($title.' '.$heading),
                $heading !== '' && $heading !== $title ? $title.': '.$heading : $title,
                $body,
                MalaysianStates::mentionedIn($allText),
                AlertNormaliser::time($issue['issued'] ?? $row['valid_from'] ?? null),
                AlertNormaliser::time($row['valid_to'] ?? null),
                'https://www.met.gov.my/',
            );
        }

        return $items;
    }
}
