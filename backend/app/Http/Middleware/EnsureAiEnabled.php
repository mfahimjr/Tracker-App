<?php

namespace App\Http\Middleware;

use App\Support\Ai\AiManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** tracker-2-phase4-ai, requirement 9.4: a Manager can turn AI off, and then every AI route answers 403. */
class EnsureAiEnabled
{
    public function __construct(private readonly AiManager $ai) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->ai->enabled()) {
            return response()->json(['message' => 'AI features are turned off.', 'code' => 'ai_disabled'], 403);
        }

        return $next($request);
    }
}
