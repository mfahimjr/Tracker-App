<?php

namespace Tests\Feature;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Guards for out-of-scope features and drift between the frontend constants and backend enums.
class GuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_route_mentions_payroll_and_the_endpoint_is_404(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsStringIgnoringCase('payroll', $route->uri());
        }

        $this->getJson('/api/payroll')->assertNotFound();
    }

    public function test_no_register_or_demo_reset_routes_exist(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/register|demo-reset|reset-demo/i', $route->uri());
        }

        $this->postJson('/api/register', [])->assertNotFound();
        $this->postJson('/api/demo-reset')->assertNotFound();
    }

    public function test_demo_login_route_is_absent_outside_local(): void
    {
        $this->assertFalse($this->app->environment('local'));

        $uris = collect(Route::getRoutes())->map(fn ($route) => $route->uri());

        $this->assertFalse($uris->contains('api/demo-login'));
    }

    public function test_new_tables_have_no_floating_point_columns(): void
    {
        $forbidden = ['float', 'double', 'decimal', 'real', 'numeric'];

        foreach (['projects', 'project_members', 'project_stage_statuses', 'tasks'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");

            foreach (Schema::getColumns($table) as $column) {
                $this->assertNotContains(
                    strtolower($column['type_name']),
                    $forbidden,
                    "{$table}.{$column['name']} must not be a float, double or decimal column",
                );
            }
        }
    }

    public function test_frontend_stages_match_backend_enum_names_and_order(): void
    {
        $frontend = $this->tsStringArray(base_path('../frontend/src/config/lifecycle.ts'), 'STAGES');

        $this->assertSame(array_map(fn (LifecycleStage $s) => $s->label(), LifecycleStage::ordered()), $frontend);
    }

    public function test_frontend_stage_statuses_match_backend_enum_names_and_order(): void
    {
        $frontend = $this->tsStringArray(base_path('../frontend/src/config/lifecycle.ts'), 'STAGE_STATUSES');

        $this->assertSame(array_map(fn (StageStatus $s) => $s->value, StageStatus::cases()), $frontend);

        foreach (StageStatus::cases() as $status) {
            $this->assertSame($status->index(), array_search($status->value, $frontend, true));
        }
    }

    public function test_env_example_contains_no_secrets(): void
    {
        $env = [];

        foreach (file(base_path('.env.example'), FILE_IGNORE_NEW_LINES) as $line) {
            if (preg_match('/^([A-Z0-9_]+)=(.*)$/', trim($line), $m)) {
                $env[$m[1]] = trim($m[2], " \"'");
            }
        }

        $this->assertSame('', $env['APP_KEY']);

        foreach ($env as $key => $value) {
            if (str_contains($key, 'PASSWORD') || str_contains($key, 'SECRET')) {
                $this->assertContains($value, ['', 'null'], "{$key} must be empty in .env.example");
            }
        }
    }

    /** @return array<int, string> */
    private function tsStringArray(string $path, string $name): array
    {
        $source = file_get_contents($path);
        $this->assertNotFalse($source);
        $this->assertSame(1, preg_match('/export const '.$name.' = \[(.*?)\] as const/s', $source, $m));
        preg_match_all("/'([^']*)'/", $m[1], $items);

        return $items[1];
    }
}
