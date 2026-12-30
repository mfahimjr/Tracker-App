<?php

namespace App\Http\Controllers;

use App\Models\AiUsage;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Setting;
use App\Support\Ai\AiManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * tracker-2-phase4-ai, requirements 2.7, 9.3 and 9.4. Managers only: the on/off switch, the finance setting,
 * the provider status, index counts and this month's usage.
 */
class AiSettingController extends Controller
{
    public function show(Request $request, AiManager $ai): JsonResponse
    {
        $this->ensureManager($request);
        $tz = config('app.display_timezone');
        $monthStart = CarbonImmutable::now($tz)->startOfMonth()->utc();

        $index = DocumentVersion::query()
            ->whereIn('id', Document::query()->whereNotNull('current_version_id')->select('current_version_id'))
            ->selectRaw('index_status, count(*) as total')->groupBy('index_status')->pluck('total', 'index_status');
        $usage = AiUsage::query()->where('created_at', '>=', $monthStart)
            ->selectRaw('feature, count(*) as requests, sum(tokens_in) as tokens_in, sum(tokens_out) as tokens_out')
            ->groupBy('feature')->get();

        return response()->json(['data' => [
            'enabled' => $ai->enabled(),
            'include_finance' => $ai->includeFinance(),
            'status' => $ai->status(),
            'limits' => ['user_hourly' => (int) config('ai.user_hourly_limit'), 'daily' => (int) config('ai.daily_limit')],
            'index' => [
                'indexed' => (int) ($index['indexed'] ?? 0),
                'pending' => (int) ($index['pending'] ?? 0),
                'failed' => (int) ($index['failed'] ?? 0),
                'skipped' => (int) ($index['skipped'] ?? 0),
            ],
            'usage' => [
                'month' => $monthStart->setTimezone($tz)->format('Y-m'),
                'requests' => (int) $usage->sum('requests'),
                'tokens_in' => (int) $usage->sum('tokens_in'),
                'tokens_out' => (int) $usage->sum('tokens_out'),
                'by_feature' => $usage->map(fn ($u) => ['feature' => $u->feature, 'requests' => (int) $u->requests])->values()->all(),
            ],
        ]]);
    }

    public function update(Request $request, AiManager $ai): JsonResponse
    {
        $this->ensureManager($request);
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'include_finance' => ['sometimes', 'boolean'],
        ]);
        foreach ($data as $key => $value) {
            Setting::write('ai.'.$key, (bool) $value, $request->user());
        }
        activity('ai')->causedBy($request->user())->withProperties($data)->event('settings changed')->log('AI settings changed');

        return $this->show($request, $ai);
    }

    private function ensureManager(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(['CEO', 'Admin']), 403, 'Only Managers can change AI settings.');
    }
}
