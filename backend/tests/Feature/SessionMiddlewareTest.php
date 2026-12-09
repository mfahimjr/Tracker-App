<?php

namespace Tests\Feature;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\TestCase;

class SessionMiddlewareTest extends TestCase
{
    /**
     * Running cookie encryption or the session twice double-encrypts the session cookie,
     * so browsers were logged out right after their first authenticated request.
     */
    public function test_api_routes_run_cookie_encryption_and_session_once(): void
    {
        $router = $this->app->make(Router::class);

        foreach (['api/me', 'api/v1/projects'] as $uri) {
            $route = $router->getRoutes()->match(request()->create($uri, 'GET'));
            $middleware = $router->gatherRouteMiddleware($route);

            $this->assertCount(1, array_keys($middleware, EncryptCookies::class), $uri);
            $this->assertCount(1, array_keys($middleware, StartSession::class), $uri);
            $this->assertNotContains(EnsureFrontendRequestsAreStateful::class, $middleware, $uri);
        }
    }
}
