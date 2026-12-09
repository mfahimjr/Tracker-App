<?php

namespace Tests\Feature;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/dashboard/summary')->assertUnauthorized();
    }

    public function test_empty_dataset_returns_zeros(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.projects', ['total' => 0, 'active' => 0, 'completed' => 0, 'overdue' => 0, 'on_hold' => 0, 'upcoming' => 0])
            ->assertJsonPath('data.tasks', ['pending' => 0, 'completed' => 0, 'overdue' => 0])
            ->assertJsonPath('data.matrix', []);
    }

    public function test_counts_match_visible_projects_and_writes_clear_cache(): void
    {
        $admin = $this->userWithRole('Admin');
        $past = now()->subDays(5)->toDateString();
        $future = now()->addDays(9)->toDateString();

        $done = Project::factory()->withStages(StageStatus::Complete)->create(['deadline' => $past]);
        $hold = Project::factory()->withStages([0 => StageStatus::Complete, 1 => StageStatus::OnHold, 2 => StageStatus::NotStarted])->create(['deadline' => $future]);
        $late = Project::factory()->withStages([0 => StageStatus::Complete, 1 => StageStatus::InProgress])->create(['deadline' => $past]);
        Project::factory()->withStages(StageStatus::NotStarted)->create(['deadline' => $future]);

        Task::factory()->create(['project_id' => $late->id, 'completed_at' => null, 'due_date' => $past]);
        Task::factory()->create(['project_id' => $late->id, 'completed_at' => now(), 'due_date' => $past]);

        $res = $this->actingAs($admin)->getJson('/api/v1/dashboard/summary')->assertOk();
        $res->assertJsonPath('data.projects', ['total' => 4, 'active' => 1, 'completed' => 1, 'overdue' => 1, 'on_hold' => 1, 'upcoming' => 1])
            ->assertJsonPath('data.tasks', ['pending' => 1, 'completed' => 1, 'overdue' => 1])
            ->assertJsonCount(2, 'data.upcoming_deadlines')
            ->assertJsonPath('data.matrix.0.stages.0', 0);
        $this->assertSame(
            4,
            array_sum(array_column($res->json('data.status_distribution'), 'count')),
        );

        // A task write clears the cache, so the next call sees it.
        Task::factory()->create(['project_id' => $done->id, 'completed_at' => null, 'due_date' => null]);
        $this->actingAs($admin)->getJson('/api/v1/dashboard/summary')
            ->assertJsonPath('data.tasks.pending', 2);

        // A project write clears it too.
        $hold->delete();
        $this->actingAs($admin)->getJson('/api/v1/dashboard/summary')
            ->assertJsonPath('data.projects.total', 3);
    }

    public function test_staff_only_counts_projects_they_can_view(): void
    {
        $staff = $this->userWithRole('Staff');
        Project::factory()->withStages(StageStatus::Complete)->create(['owner_id' => $staff->id]);
        Project::factory()->withStages(StageStatus::Complete)->create();

        $this->actingAs($staff)->getJson('/api/v1/dashboard/summary')
            ->assertOk()->assertJsonPath('data.projects.total', 1);
    }
}
