<?php

namespace App\Http\Controllers;

use App\Support\Ai\AiManager;
use Illuminate\Http\JsonResponse;

class AppConfigController extends Controller
{
    public function show(AiManager $ai): JsonResponse
    {
        return response()->json([
            'workspace' => 'Pepper Labs Demo Workspace',
            'demo_logins' => app()->environment('local'),
            // tracker-2-phase4-ai, requirements 1.4 and 9.4: the Frontend hides AI when off and labels demo output.
            'ai' => ['enabled' => $ai->enabled(), 'mode' => $ai->status()['mode']],
        ]);
    }
}
