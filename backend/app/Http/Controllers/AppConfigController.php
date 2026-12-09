<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class AppConfigController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'workspace' => 'Pepper Labs Demo Workspace',
            'demo_logins' => app()->environment('local'),
        ]);
    }
}
