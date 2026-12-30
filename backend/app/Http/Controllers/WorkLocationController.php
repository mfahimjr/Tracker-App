<?php

namespace App\Http\Controllers;

use App\Models\WorkLocation;
use App\Support\Geocoding\GeocoderManager;
use App\Support\Geocoding\GeocodingFailed;
use App\Support\MalaysianStates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Managers edit work locations, including the state and district used to match alerts (tracker-2-phase4-
 * integrations, requirements 2.7 and 4.1). "Suggest coordinates" only returns a result; the Manager confirms
 * it by saving the form.
 */
class WorkLocationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->ensureManager($request);
        $location = WorkLocation::create($this->validated($request, true));

        return response()->json(['data' => $location], Response::HTTP_CREATED);
    }

    public function update(Request $request, WorkLocation $workLocation): JsonResponse
    {
        $this->ensureManager($request);
        $workLocation->update($this->validated($request, false));

        return response()->json(['data' => $workLocation]);
    }

    public function suggest(Request $request, GeocoderManager $geocoder): JsonResponse
    {
        $this->ensureManager($request);
        $address = $request->validate(['address' => ['required', 'string', 'min:3', 'max:300']])['address'];
        try {
            $result = $geocoder->forward($address);
        } catch (GeocodingFailed) {
            return response()->json(['message' => 'The address could not be looked up right now. Enter the coordinates yourself or try again.'], 503);
        }

        return response()->json(['data' => $result?->toArray(), 'demo' => $geocoder->status()['mode'] === 'demo']);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$required, 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:300'],
            'latitude' => [$required, 'numeric', 'between:-90,90'],
            'longitude' => [$required, 'numeric', 'between:-180,180'],
            'radius_m' => [$required, 'integer', 'min:20', 'max:5000'],
            'is_office' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'state' => ['nullable', Rule::in(MalaysianStates::ALL)],
            'district' => ['nullable', 'string', 'max:80'],
        ]);
    }

    private function ensureManager(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(['CEO', 'Admin']), 403, 'Only Managers can change work locations.');
    }
}
