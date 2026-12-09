<?php

namespace Tests\Feature;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarApiTest extends TestCase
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
        $this->getJson('/api/v1/calendar?from=2026-01-01&to=2026-01-31')->assertUnauthorized();
    }

    public function test_rejects_missing_reversed_and_oversized_ranges(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)->getJson('/api/v1/calendar')
            ->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);

        $this->actingAs($admin)->getJson('/api/v1/calendar?from=2026-02-01&to=2026-01-01')
            ->assertUnprocessable()->assertJsonValidationErrors(['to']);

        $this->actingAs($admin)->getJson('/api/v1/calendar?from=2026-01-01&to=2026-04-12')
            ->assertUnprocessable()->assertJsonValidationErrors(['to']);

        $this->actingAs($admin)->getJson('/api/v1/calendar?from=nope&to=2026-01-01')
            ->assertUnprocessable()->assertJsonValidationErrors(['from']);
    }

    public function test_accepts_a_range_of_exactly_100_days(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)->getJson('/api/v1/calendar?from=2026-01-01&to=2026-04-11')
            ->assertOk();
    }

    public function test_empty_dataset_returns_no_events(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)->getJson('/api/v1/calendar?from=2026-01-01&to=2026-01-31')
            ->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_returns_inclusive_events_sorted_by_date(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->withStages(StageStatus::NotStarted)
            ->create(['start_date' => '2026-01-01', 'deadline' => '2026-01-31']);
        Project::factory()->withStages(StageStatus::NotStarted)
            ->create(['start_date' => '2025-06-01', 'deadline' => '2025-07-01']);
        Task::factory()->create(['project_id' => $project->id, 'due_date' => '2026-01-15']);
        Task::factory()->create(['project_id' => $project->id, 'due_date' => '2026-02-01']);

        $res = $this->actingAs($admin)->getJson('/api/v1/calendar?from=2026-01-01&to=2026-01-31')
            ->assertOk();

        $this->assertSame(
            [['project_start', '2026-01-01'], ['task_due', '2026-01-15'], ['project_deadline', '2026-01-31']],
            array_map(fn ($e) => [$e['type'], $e['date']], $res->json('data')),
        );
    }

    public function test_staff_only_sees_events_for_projects_they_can_view(): void
    {
        $staff = $this->userWithRole('Staff');
        $mine = Project::factory()->withStages(StageStatus::NotStarted)
            ->create(['owner_id' => $staff->id, 'start_date' => '2026-01-05', 'deadline' => '2026-03-01']);
        $other = Project::factory()->withStages(StageStatus::NotStarted)
            ->create(['start_date' => '2026-01-06', 'deadline' => '2026-03-01']);
        Task::factory()->create(['project_id' => $other->id, 'due_date' => '2026-01-07']);

        $res = $this->actingAs($staff)->getJson('/api/v1/calendar?from=2026-01-01&to=2026-01-31')
            ->assertOk();

        $this->assertSame([$mine->id], array_values(array_unique(array_column($res->json('data'), 'project_id'))));
    }
}
