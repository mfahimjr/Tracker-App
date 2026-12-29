<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardAnalyticsRequest;
use App\Support\DashboardAnalytics;
use App\Support\DashboardCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

// tracker-2-phase2-extras, requirement 6. Every series covers only what the viewer may see.
class DashboardAnalyticsController extends Controller
{
    public function show(DashboardAnalyticsRequest $request): JsonResponse
    {
        $user = $request->user();
        $range = $request->validated('range') ?? '90d';

        $data = Cache::remember(
            DashboardCache::analyticsKey($user, $range),
            DashboardCache::ANALYTICS_TTL_SECONDS,
            fn () => (new DashboardAnalytics($user, $range))->build(),
        );

        return response()->json(['data' => $data]);
    }
}
