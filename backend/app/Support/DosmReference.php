<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Consumer price inflation from OpenDOSM through data.gov.my (master prompt section 15).
 * These are reference figures for costing, labelled with their source, and never expenses.
 * Demo mode, or a failed request, returns illustrative figures labelled "Demo".
 */
class DosmReference
{
    private const DEMO = ['date' => '2026-10-01', 'index' => 134.2, 'inflation_pct' => 1.6];

    /**
     * @return array{source: string, dataset: string, date: string, index: float, inflation_pct: float, fetched_at: string, note: string}
     */
    public function inflation(): array
    {
        if (config('services.dosm.mode') === 'live') {
            try {
                return Cache::remember('dosm:cpi-headline', now()->addDay(), fn () => $this->fetch());
            } catch (Throwable $e) {
                Log::warning('OpenDOSM request failed', ['error' => $e->getMessage()]);
            }
        }

        return [
            'source' => 'Demo',
            'dataset' => 'cpi_headline_inflation',
            'date' => self::DEMO['date'],
            'index' => self::DEMO['index'],
            'inflation_pct' => self::DEMO['inflation_pct'],
            'fetched_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'note' => 'Illustrative figure for the demo. Set DOSM_MODE=live for OpenDOSM data.',
        ];
    }

    /**
     * @return array{source: string, dataset: string, date: string, index: float, inflation_pct: float, fetched_at: string, note: string}
     */
    private function fetch(): array
    {
        $rows = Http::baseUrl((string) config('services.dosm.base_url'))
            ->timeout((int) config('services.dosm.timeout'))
            ->get('/data-catalogue', ['id' => 'cpi_headline_inflation', 'sort' => '-date', 'limit' => 12])
            ->throw()->json();

        $overall = collect(is_array($rows) ? $rows : [])->first(fn ($r) => ($r['division'] ?? 'overall') === 'overall');
        if (! $overall || ! isset($overall['date'], $overall['inflation_yoy'])) {
            throw new \RuntimeException('unexpected OpenDOSM response');
        }

        return [
            'source' => 'OpenDOSM',
            'dataset' => 'cpi_headline_inflation',
            'date' => (string) $overall['date'],
            'index' => (float) ($overall['index'] ?? 0),
            'inflation_pct' => (float) $overall['inflation_yoy'],
            'fetched_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'note' => 'Consumer price index, year-on-year. Reference only, not an expense.',
        ];
    }
}
