<?php

use App\Http\Middleware\EnsureAiEnabled;
use App\Http\Middleware\EnsureAiNoticeAccepted;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Folder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Session auth comes from the `web` group in routes/api.php (spec 7.2). Do not also call
        // statefulApi(): it runs cookie encryption and the session a second time for browser
        // requests, the session cookie no longer decrypts, and users are logged out after one request.

        // The SPA has no login page to redirect to, so guests get a 401 instead of a redirect.
        $middleware->redirectGuestsTo(fn () => null);

        // tracker-2-phase4-ai: the Manager switch and the privacy notice.
        $middleware->alias([
            'ai.enabled' => EnsureAiEnabled::class,
            'ai.notice' => EnsureAiNoticeAccepted::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Directories: a missing item and one the user may not see answer with the same body (spec 5.6).
        $exceptions->render(function (NotFoundHttpException $e) {
            $previous = $e->getPrevious();
            if ($previous instanceof ModelNotFoundException && in_array($previous->getModel(), [Folder::class, Document::class, DocumentVersion::class], true)) {
                return response()->json(['message' => 'Not Found'], 404);
            }
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
