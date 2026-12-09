<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role, bool $active = true): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['is_active' => $active]);
        $user->assignRole($role);

        return $user;
    }

    public function test_requires_authentication(): void
    {
        $project = Project::factory()->create();

        $this->getJson("/api/v1/projects/{$project->id}/tasks")->assertUnauthorized();
    }

    public function test_admin_creates_and_lists_tasks(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->create();

        $this->actingAs($admin)->postJson("/api/v1/projects/{$project->id}/tasks", [
            'text' => 'Draft agenda', 'owner_id' => $admin->id, 'due' => '2026-03-01', 'priority' => 'High',
        ])->assertCreated()
            ->assertJsonPath('data.text', 'Draft agenda')
            ->assertJsonPath('data.priority', 'High')
            ->assertJsonPath('data.done', false);

        $this->actingAs($admin)->getJson("/api/v1/projects/{$project->id}/tasks")
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_inactive_owner_is_rejected(): void
    {
        $admin = $this->userWithRole('Admin');
        $inactive = User::factory()->create(['is_active' => false]);
        $project = Project::factory()->create();

        $this->actingAs($admin)->postJson("/api/v1/projects/{$project->id}/tasks", [
            'text' => 'x', 'owner_id' => $inactive->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('owner_id');
    }

    public function test_done_sets_and_clears_completed_at(): void
    {
        $admin = $this->userWithRole('Admin');
        $task = Task::factory()->create();

        $this->actingAs($admin)->patchJson("/api/v1/tasks/{$task->id}", ['done' => true])
            ->assertOk()->assertJsonPath('data.done', true);
        $this->assertNotNull($task->refresh()->completed_at);

        $this->actingAs($admin)->patchJson("/api/v1/tasks/{$task->id}", ['done' => false])
            ->assertOk()->assertJsonPath('data.done', false)->assertJsonPath('data.completed_at', null);
        $this->assertNull($task->refresh()->completed_at);
    }

    public function test_delete_is_manager_only(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $task = Task::factory()->create(['owner_id' => $staff->id]);

        $this->actingAs($staff)->deleteJson("/api/v1/tasks/{$task->id}")->assertForbidden();
        $this->actingAs($admin)->deleteJson("/api/v1/tasks/{$task->id}")->assertNoContent();
        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }
}
