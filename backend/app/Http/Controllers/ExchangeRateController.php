<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Support\DosmReference;
use App\Support\ExchangeRates;
use Illuminate\Http\JsonResponse;

// Master prompt sections 14 and 15: exchange rates with their source and last sync, and DOSM reference figures.
class ExchangeRateController extends Controller
{
    public function index(ExchangeRates $rates): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);
        $rows = [];
        foreach (Currency::cases() as $currency) {
            if ($currency === Currency::MYR) {
                continue;
            }
            $row = ExchangeRate::query()->where('currency', $currency->value)
                ->orderByDesc('effective_date')->orderByRaw("CASE WHEN source = 'BNM' THEN 0 ELSE 1 END")->first();
            $rows[] = [
                'currency' => $currency->value,
                'rate' => $row ? (float) $row->rate : null,
                'effective_date' => $row?->effective_date->toDateString(),
                'source' => $row?->source,
            ];
        }

        return response()->json(['data' => [
            'mode' => $rates->mode(),
            'last_sync' => ExchangeRate::query()->max('fetched_at'),
            'rates' => $rows,
        ]]);
    }

    public function sync(ExchangeRates $rates): JsonResponse
    {
        $this->authorize('update', Invoice::class);
        $result = $rates->sync();

        return response()->json(['data' => $result]);
    }

    public function inflation(DosmReference $dosm): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);

        return response()->json(['data' => $dosm->inflation()]);
    }
}
