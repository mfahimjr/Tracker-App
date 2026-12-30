<?php

namespace App\Http\Controllers;

use App\Support\IntegrationStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** tracker-2-phase4-integrations, requirement 8.2. Managers only; modes and outcomes, never secrets. */
class IntegrationStatusController extends Controller
{
    public function __invoke(Request $request, IntegrationStatus $status): JsonResponse
    {
        abort_unless($request->user()->hasAnyRole(['CEO', 'Admin']), 403);

        return response()->json(['data' => $status->all()]);
    }
}
