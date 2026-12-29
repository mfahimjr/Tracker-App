<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AppConfigTest extends TestCase
{
    use RefreshDatabase;

    private function useLocalEnvironment(): void
    {
        $this->app['env'] = 'local';

        // CSRF is skipped only while the environment is "testing", so skip it explicitly here.
        $this->withoutMiddleware(PreventRequestForgery::class);

        // Routes are registered at boot, so load them again under the local environment.
        Route::prefix('api')->group(base_path('routes/api.php'));
        Route::getRoutes()->refreshNameLookups();
    }

    private function makeUser(string $role, bool $active = true): User
    {
        $user = User::factory()->create(['is_active' => $active]);
        $user->assignRole($role);

        return $user;
    }

    public function test_app_config_is_public_and_hides_demo_logins_outside_local(): void
    {
        $this->getJson('/api/app-config')
            ->assertOk()
            ->assertExactJson(['workspace' => 'Pepper Labs Demo Workspace', 'demo_logins' => false, 'ai' => ['enabled' => true, 'mode' => 'demo']]);
    }

    public function test_app_config_enables_demo_logins_in_local(): void
    {
        $this->useLocalEnvironment();

        $this->getJson('/api/app-config')->assertOk()->assertJsonPath('demo_logins', true);
    }

    public function test_demo_login_route_is_absent_outside_local(): void
    {
        $this->postJson('/api/demo-login', ['role' => 'Staff'])->assertStatus(404);
    }

    public function test_demo_login_signs_in_first_active_user_of_the_role(): void
    {
        $this->seed(RoleSeeder::class);
        $this->makeUser('Staff', false);
        $first = $this->makeUser('Staff');
        $this->makeUser('Staff');
        $this->useLocalEnvironment();

        $this->postJson('/api/demo-login', ['role' => 'Staff'])
            ->assertOk()
            ->assertJsonPath('data.id', $first->id)
            ->assertJsonPath('data.role', 'Staff');

        $this->assertAuthenticatedAs($first, 'web');
    }

    public function test_demo_login_rejects_an_invalid_role(): void
    {
        $this->seed(RoleSeeder::class);
        $this->useLocalEnvironment();

        $this->postJson('/api/demo-login', ['role' => 'Root'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertGuest();
    }

    public function test_demo_login_is_throttled(): void
    {
        $this->seed(RoleSeeder::class);
        $this->useLocalEnvironment();

        // Guest requests share one throttle key, so a signed-in session would split the count.
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/demo-login', ['role' => 'Root'])->assertUnprocessable();
        }

        $this->postJson('/api/demo-login', ['role' => 'Root'])->assertStatus(429);
    }
}
