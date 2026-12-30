<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** tracker-2-phase4-ai, requirement 4.6: AI features answer 403 until the user accepts the privacy notice. */
class EnsureAiNoticeAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->ai_notice_accepted_at === null) {
            return response()->json(['message' => 'Read and accept the AI privacy notice first.', 'code' => 'ai_notice_required'], 403);
        }

        return $next($request);
    }
}
