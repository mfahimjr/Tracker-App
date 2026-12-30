<?php

namespace App\Support;

use App\Enums\Currency;
use App\Models\ExchangeRate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bank Negara Malaysia exchange rates (master prompt section 14). In demo mode, or when BNM
 * cannot be reached, fixed rates labelled "Demo" are used, and never presented as BNM figures.
 * History is kept: each sync adds rows for its effective date.
 */
class ExchangeRates
{
    /** MYR per unit, used in demo mode. Illustrative values, not market data. */
    public const DEMO_RATES = ['USD' => 4.45, 'SGD' => 3.31, 'EUR' => 4.70, 'GBP' => 5.60, 'AUD' => 2.90];

    public function mode(): string
    {
        return config('services.bnm.mode') === 'live' ? 'live' : 'demo';
    }

    /**
     * Fetch and store today's rates. Returns the source used and the number of currencies stored.
     *
     * @return array{source: string, stored: int, error: string|null}
     */
    public function sync(): array
    {
        $error = null;
        if ($this->mode() === 'live') {
            try {
                return ['source' => 'BNM', 'stored' => $this->syncFromBnm(), 'error' => null];
            } catch (Throwable $e) {
                $error = 'BNM could not be reached: '.$e->getMessage();
                Log::warning('BNM exchange rate sync failed', ['error' => $e->getMessage()]);
            }
        }

        $today = CarbonImmutable::now(config('app.display_timezone'))->toDateString();
        foreach (self::DEMO_RATES as $currency => $rate) {
            ExchangeRate::query()->updateOrCreate(
                ['currency' => $currency, 'effective_date' => $today, 'source' => 'Demo'],
                ['rate' => $rate, 'fetched_at' => now()],
            );
        }

        return ['source' => 'Demo', 'stored' => count(self::DEMO_RATES), 'error' => $error];
    }

    private function syncFromBnm(): int
    {
        $response = Http::baseUrl((string) config('services.bnm.base_url'))
            ->timeout((int) config('services.bnm.timeout'))
            ->withHeaders(['Accept' => 'application/vnd.BNM.API.v1+json'])
            ->get('/exchange-rate', ['session' => '1700', 'quote' => 'rm'])
            ->throw();

        $wanted = array_keys(self::DEMO_RATES);
        $stored = 0;
        foreach ((array) $response->json('data', []) as $row) {
            $code = $row['currency_code'] ?? null;
            $middle = $row['rate']['middle_rate'] ?? null;
            $date = $row['rate']['date'] ?? null;
            if (! in_array($code, $wanted, true) || ! is_numeric($middle) || ! $date) {
                continue;
            }
            $unit = max(1, (int) ($row['unit'] ?? 1));
            ExchangeRate::query()->updateOrCreate(
                ['currency' => $code, 'effective_date' => $date, 'source' => 'BNM'],
                ['rate' => round((float) $middle / $unit, 6), 'fetched_at' => now()],
            );
            $stored++;
        }
        if ($stored === 0) {
            throw new \RuntimeException('the response held no usable rates');
        }

        return $stored;
    }

    /**
     * The latest rate for a currency, syncing once if none is stored. MYR is always 1.
     *
     * @return array{rate: float, date: string|null, source: string}
     */
    public function latest(Currency|string $currency): array
    {
        $code = $currency instanceof Currency ? $currency->value : $currency;
        if ($code === 'MYR') {
            return ['rate' => 1.0, 'date' => null, 'source' => 'MYR'];
        }
        $row = $this->latestRow($code);
        if ($row === null) {
            $this->sync();
            $row = $this->latestRow($code);
        }

        return ['rate' => (float) $row->rate, 'date' => $row->effective_date->toDateString(), 'source' => $row->source];
    }

    /** Latest rate per currency, BNM preferred over Demo on the same date. */
    private function latestRow(string $code): ?ExchangeRate
    {
        return ExchangeRate::query()->where('currency', $code)
            ->orderByDesc('effective_date')->orderByRaw("CASE WHEN source = 'BNM' THEN 0 ELSE 1 END")->first();
    }

    /** Converts minor units of a currency to sen, rounded half up. */
    public static function toSen(int $amountMinor, float $rate): int
    {
        return (int) round($amountMinor * $rate, 0, PHP_ROUND_HALF_UP);
    }
}
