<?php

namespace App\Http\Controllers;

use App\Http\Resources\AlertResource;
use App\Jobs\FetchAlertsJob;
use App\Models\Alert;
use App\Support\MalaysianStates;
use App\Support\Weather\AlertMatcher;
use App\Support\Weather\WeatherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * tracker-2-phase4-integrations, requirements 5.1 to 5.4. Alerts are public safety information, so any
 * signed-in user may read them. `mine=1` limits the list to the user's own states.
 */
class AlertController extends Controller
{
    public function index(Request $request, AlertMatcher $matcher, WeatherService $weather): AnonymousResourceCollection
    {
        $data = $request->validate([
            'state' => ['nullable', Rule::in(MalaysianStates::ALL)],
            'type' => ['nullable', Rule::in(['weather', 'flood'])],
            'mine' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $states = $request->boolean('mine') ? $matcher->statesFor($request->user()) : [];

        $alerts = Alert::query()->active()
            ->when($data['state'] ?? null, fn ($q, $state) => $q->forStates([$state]))
            ->when($request->boolean('mine'), fn ($q) => $q->forStates($states))
            ->when($data['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            // Most serious first, then newest.
            ->orderByRaw("CASE severity WHEN 'danger' THEN 0 WHEN 'warning' THEN 1 WHEN 'watch' THEN 2 ELSE 3 END")
            ->orderByDesc('issued_at')->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 20))->withQueryString();

        return AlertResource::collection($alerts)->additional(['meta' => [
            'states' => $states,
            'last_updated' => ['weather' => $weather->lastUpdated('weather'), 'flood' => $weather->lastUpdated('flood')],
            'mode' => ['weather' => $weather->status('weather')['mode'], 'flood' => $weather->status('flood')['mode']],
        ]]);
    }

    public function show(Alert $alert): AlertResource
    {
        return new AlertResource($alert);
    }

    public function refresh(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasAnyRole(['CEO', 'Admin']), 403, 'Only Managers can refresh alerts.');
        FetchAlertsJob::dispatch();

        return response()->json(['message' => 'Alerts are being refreshed.'], Response::HTTP_ACCEPTED);
    }
}
