<?php

namespace Tests\Feature\Properties;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UnauthenticatedRejectionPropertyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Feature: tracker-2-foundation, Property 10: Unauthenticated requests are rejected
     *
     * For every registered route whose URI starts with api/v1, an unauthenticated request with a
     * plausible payload returns 401 and leaves the project and task counts unchanged.
     *
     * Validates: Requirements 9.1, 9.2
     */
    public function test_unauthenticated_requests_to_api_v1_routes_are_rejected(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $project = Project::factory()->create(['owner_id' => $owner->id]);
        Task::factory()->count(3)->create(['project_id' => $project->id]);

        $projects = Project::count();
        $tasks = Task::count();

        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            if (! str_starts_with($route->uri(), 'api/v1')) {
                continue;
            }

            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
            $payload = [
                'name' => 'Unauthorized project',
                'title' => 'Unauthorized task',
                'description' => 'Should never be stored',
                'owner_id' => $owner->id,
                'status' => 'In Progress',
                'stage' => 1,
                'project_id' => $project->id,
            ];

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->json($method, $uri, in_array($method, ['GET', 'DELETE'], true) ? [] : $payload);

                $response->assertUnauthorized();
                $this->assertSame($projects, Project::count(), "{$method} {$uri} changed project count");
                $this->assertSame($tasks, Task::count(), "{$method} {$uri} changed task count");
                $checked++;
            }
        }

        $this->assertGreaterThan(0, $checked, 'No api/v1 routes were checked');
    }
}
