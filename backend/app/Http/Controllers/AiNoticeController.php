<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** tracker-2-phase4-ai, requirement 4.6: the AI privacy notice, accepted once per user. */
class AiNoticeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => ['accepted_at' => $request->user()->ai_notice_accepted_at?->utc()->format('Y-m-d\TH:i:s\Z')]]);
    }

    public function accept(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->ai_notice_accepted_at === null) {
            $user->forceFill(['ai_notice_accepted_at' => now()])->save();
            activity('ai')->causedBy($user)->event('notice accepted')->log('AI privacy notice accepted');
        }

        return $this->show($request);
    }
}
