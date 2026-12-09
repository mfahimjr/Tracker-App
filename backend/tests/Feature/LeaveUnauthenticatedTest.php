<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// Spec 12.2, 16.1: every Leave_API route rejects an unauthenticated request with 401.
// Routes are read from the router, so new leave routes are covered without editing this test.
class LeaveUnauthenticatedTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_leave_api_route_returns_401_without_authentication(): void
    {
        $endpoints = $this->leaveApiEndpoints();

        // Guards against a prefix change that would make the loop below check nothing.
        $this->assertNotEmpty($endpoints);
        $this->assertContains('GET api/v1/leaves', $endpoints);
        $this->assertContains('POST api/v1/leaves', $endpoints);
        $this->assertContains('PUT api/v1/leave-entitlements', $endpoints);

        foreach ($endpoints as $endpoint) {
            [$method, $uri] = explode(' ', $endpoint, 2);

            // Route parameters get a placeholder id. Authentication runs before model binding.
            $url = '/'.preg_replace('/\{[^}]+\}/', '1', $uri);

            $this->json($method, $url)->assertUnauthorized();
        }

        $this->assertGuest('web');
    }

    /** @return array<int, string> Entries of the form "METHOD uri". */
    private function leaveApiEndpoints(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => str_starts_with($route->uri(), 'api/v1/leaves')
                || str_starts_with($route->uri(), 'api/v1/leave-entitlements'))
            ->flatMap(fn (RoutingRoute $route) => collect($route->methods())
                ->reject(fn (string $method) => $method === 'HEAD')
                ->map(fn (string $method) => "{$method} {$route->uri()}"))
            ->unique()
            ->values()
            ->all();
    }
}
