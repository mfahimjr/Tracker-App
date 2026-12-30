<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ProjectAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_unauthenticated_requests_are_rejected_on_every_endpoint(): void
    {
        $project = Project::factory()->create();
        $task = Task::factory()->create(['project_id' => $project->id]);

        $this->postJson('/api/v1/projects', [])->assertUnauthorized();
        $this->getJson("/api/v1/projects/{$project->id}")->assertUnauthorized();
        $this->patchJson("/api/v1/projects/{$project->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/projects/{$project->id}")->assertUnauthorized();
        $this->postJson("/api/v1/projects/{$project->id}/tasks", [])->assertUnauthorized();
        $this->patchJson("/api/v1/tasks/{$task->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/tasks/{$task->id}")->assertUnauthorized();
    }

    public function test_staff_cannot_view_or_change_projects_they_do_not_belong_to(): void
    {
        $staff = $this->userWithRole('Staff');
        $project = Project::factory()->create();
        $task = Task::factory()->create(['project_id' => $project->id]);

        $this->actingAs($staff)->getJson("/api/v1/projects/{$project->id}")->assertNotFound(); // phase2-extras 3.10: hidden projects are 404
        $this->actingAs($staff)->getJson("/api/v1/projects/{$project->id}/tasks")->assertForbidden();
        $this->actingAs($staff)->postJson("/api/v1/projects/{$project->id}/tasks", ['text' => 'x'])->assertForbidden();
        $this->actingAs($staff)->patchJson("/api/v1/projects/{$project->id}", ['name' => 'New'])->assertForbidden();
        $this->actingAs($staff)->deleteJson("/api/v1/projects/{$project->id}")->assertForbidden();
        $this->actingAs($staff)->patchJson("/api/v1/tasks/{$task->id}", ['text' => 'Hack'])->assertForbidden();
        $this->actingAs($staff)->deleteJson("/api/v1/tasks/{$task->id}")->assertForbidden();

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => $project->name]);
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'text' => $task->text]);
    }

    public function test_staff_can_view_owned_and_member_projects_but_not_modify_them(): void
    {
        $staff = $this->userWithRole('Staff');
        $owned = Project::factory()->withStages()->create(['owner_id' => $staff->id]);
        $member = Project::factory()->withStages()->create();
        $member->members()->attach($staff->id);
        Project::factory()->withStages()->create();

        $this->actingAs($staff)->getJson("/api/v1/projects/{$owned->id}")->assertOk();
        $this->actingAs($staff)->getJson("/api/v1/projects/{$member->id}")->assertOk();
        $this->actingAs($staff)->getJson('/api/v1/projects')->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs($staff)->patchJson("/api/v1/projects/{$owned->id}", ['name' => 'New'])->assertForbidden();
        $this->actingAs($staff)->deleteJson("/api/v1/projects/{$member->id}")->assertForbidden();
    }

    public function test_staff_task_rights_follow_ownership(): void
    {
        $staff = $this->userWithRole('Staff');
        $project = Project::factory()->create();
        $project->members()->attach($staff->id);
        $mine = Task::factory()->create(['project_id' => $project->id, 'owner_id' => $staff->id]);
        $other = Task::factory()->create(['project_id' => $project->id]);

        $this->actingAs($staff)->postJson("/api/v1/projects/{$project->id}/tasks", ['text' => 'New'])->assertCreated();
        $this->actingAs($staff)->getJson("/api/v1/projects/{$project->id}/tasks")->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/tasks/{$mine->id}", ['done' => true])->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/tasks/{$other->id}", ['done' => true])->assertForbidden();
        $this->actingAs($staff)->deleteJson("/api/v1/tasks/{$mine->id}")->assertForbidden();
    }

    public function test_not_found_responses(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)->getJson('/api/v1/projects/999999')->assertNotFound();
        $this->actingAs($admin)->patchJson('/api/v1/projects/999999', ['name' => 'x'])->assertNotFound();
        $this->actingAs($admin)->deleteJson('/api/v1/projects/999999')->assertNotFound();
        $this->actingAs($admin)->getJson('/api/v1/projects/999999/tasks')->assertNotFound();
        $this->actingAs($admin)->postJson('/api/v1/projects/999999/tasks', ['text' => 'x'])->assertNotFound();
        $this->actingAs($admin)->patchJson('/api/v1/tasks/999999', ['done' => true])->assertNotFound();
        $this->actingAs($admin)->deleteJson('/api/v1/tasks/999999')->assertNotFound();
    }

    public function test_validation_errors_on_projects_and_tasks(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->create();
        $task = Task::factory()->create(['project_id' => $project->id]);

        $this->actingAs($admin)->patchJson("/api/v1/projects/{$project->id}", ['name' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson("/api/v1/projects/{$project->id}/tasks", [])
            ->assertUnprocessable()->assertJsonValidationErrors('text');
        $this->actingAs($admin)->postJson("/api/v1/projects/{$project->id}/tasks", ['text' => 'x', 'priority' => 'Urgent'])
            ->assertUnprocessable()->assertJsonValidationErrors('priority');
        $this->actingAs($admin)->patchJson("/api/v1/tasks/{$task->id}", ['priority' => 'Urgent'])
            ->assertUnprocessable()->assertJsonValidationErrors('priority');
        $this->actingAs($admin)->patchJson("/api/v1/tasks/{$task->id}", ['owner_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors('owner_id');
    }

    public function test_project_and_task_changes_are_logged_with_the_acting_user(): void
    {
        $admin = $this->userWithRole('Admin');

        $projectId = $this->actingAs($admin)->postJson('/api/v1/projects', [
            'name' => 'Logged', 'client' => 'Acme',
        ])->assertCreated()->json('data.id');
        $this->actingAs($admin)->patchJson("/api/v1/projects/$projectId", ['name' => 'Logged 2'])->assertOk();

        $taskId = $this->actingAs($admin)->postJson("/api/v1/projects/$projectId/tasks", ['text' => 'T'])
            ->assertCreated()->json('data.id');
        $this->actingAs($admin)->patchJson("/api/v1/tasks/$taskId", ['text' => 'T2'])->assertOk();
        $this->actingAs($admin)->deleteJson("/api/v1/tasks/$taskId")->assertNoContent();
        $this->actingAs($admin)->deleteJson("/api/v1/projects/$projectId")->assertNoContent();

        foreach ([Project::class => ['created', 'updated', 'deleted'], Task::class => ['created', 'updated', 'deleted']] as $model => $events) {
            foreach ($events as $event) {
                $entry = Activity::query()->where('subject_type', (new $model)->getMorphClass())->where('event', $event)->first();
                $this->assertNotNull($entry, "$model $event not logged");
                $this->assertSame($admin->id, $entry->causer_id, "$model $event causer");
            }
        }
    }
}
