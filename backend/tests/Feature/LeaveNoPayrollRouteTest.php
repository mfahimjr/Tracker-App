<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Leave carries no payroll linkage (spec requirements 1.5 and 16.8). GuardTest only checks URIs,
 * so this also checks route names and controller actions.
 */
class LeaveNoPayrollRouteTest extends TestCase
{
    public function test_no_api_route_uri_name_or_action_contains_payroll(): void
    {
        $apiRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/'));

        $this->assertNotEmpty($apiRoutes, 'Expected registered /api routes');
        $this->assertTrue($apiRoutes->contains(fn ($route) => str_starts_with($route->uri(), 'api/v1/leave')));

        foreach ($apiRoutes as $route) {
            foreach (['uri' => $route->uri(), 'name' => (string) $route->getName(), 'action' => $route->getActionName()] as $part => $value) {
                $this->assertStringNotContainsStringIgnoringCase(
                    'payroll',
                    $value,
                    "Route {$route->uri()} has 'payroll' in its {$part}",
                );
            }
        }
    }
}
