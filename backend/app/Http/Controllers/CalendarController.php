<?php

namespace App\Http\Controllers;

use App\Http\Requests\CalendarRequest;
use App\Support\CalendarEvents;
use Illuminate\Http\JsonResponse;

// Spec 12.2. Events for the projects the user may view, range inclusive.
class CalendarController extends Controller
{
    public function index(CalendarRequest $request, CalendarEvents $events): JsonResponse
    {
        return response()->json(['data' => $events->between($request->user(), $request->validated('from'), $request->validated('to'))]);
    }
}
