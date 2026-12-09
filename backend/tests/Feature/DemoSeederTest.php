<?php

namespace Tests\Feature;

use App\Models\LeaveApproval;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\OperationsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedDemo(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    public function test_seeds_expected_counts(): void
    {
        $this->seedDemo();

        $this->assertSame(1, User::role('CEO')->count());
        $this->assertSame(3, User::role('Admin')->count());
        $this->assertSame(26, User::role('Staff')->count());
        $this->assertSame(30, Project::count());
        $this->assertSame(300, Task::count());
    }

    public function test_all_seeded_users_use_example_com_emails(): void
    {
        $this->seedDemo();

        $this->assertSame(30, User::count());
        User::all()->each(fn (User $u) => $this->assertStringEndsWith('@example.com', $u->email));
    }

    public function test_example_project_names_are_present(): void
    {
        $this->seedDemo();

        $names = Project::pluck('name')->all();
        foreach ([
            'AI Workflow Automation Platform',
            'Digital Business Analytics Dashboard',
            'Smart Community Management System',
            'Enterprise Knowledge Assistant',
            'Business Accelerator Dashboard',
        ] as $expected) {
            $this->assertContains($expected, $names);
        }
    }

    public function test_projects_cover_a_mix_of_derived_statuses(): void
    {
        $this->seedDemo();

        $this->assertGreaterThan(0, Project::completed()->count());
        $this->assertGreaterThan(0, Project::ongoing()->count());
        $this->assertGreaterThan(0, Project::overdue()->count());
        $this->assertGreaterThan(0, Project::upcoming()->count());
        $this->assertGreaterThan(0, Project::onHold()->count());
    }

    public function test_production_environment_skips_demo_data(): void
    {
        $this->app['env'] = 'production';

        // Invoked directly: $this->seed() would prompt for confirmation in production.
        (new DatabaseSeeder)->setContainer($this->app)();

        $this->assertSame(0, User::count());
        $this->assertSame(0, Project::count());
        $this->assertSame(0, Task::count());

        $this->assertSame(0, LeaveRequest::count());
        $this->assertSame(0, LeaveApproval::count());
        $this->assertSame(0, LeaveEntitlement::count());
    }

    /** Demo users already exist, so only the environment check keeps demo leave out (spec 15.10). */
    public function test_operations_seeder_run_directly_in_production_skips_demo_leave(): void
    {
        $this->seedDemo();
        $this->app['env'] = 'production';

        // Same path as `db:seed --class=OperationsSeeder --force`, which bypasses DatabaseSeeder.
        (new OperationsSeeder)->setContainer($this->app)();

        $this->assertSame(0, LeaveRequest::count());
        $this->assertSame(0, LeaveApproval::count());
        $this->assertSame(0, LeaveEntitlement::count());
    }

    public function test_non_production_database_seeder_creates_demo_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(30, User::count());
        $this->assertSame(30, Project::count());
    }
}
