<?php

namespace Tests\Feature;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/projects')->assertUnauthorized();
        $this->getJson('/api/v1/users')->assertUnauthorized();
    }

    public function test_admin_creates_project_with_ten_stages_and_reads_it(): void
    {
        $admin = $this->userWithRole('Admin');

        $res = $this->actingAs($admin)->postJson('/api/v1/projects', [
            'name' => 'Alpha', 'client' => 'Acme', 'start' => '2026-01-01', 'deadline' => '2026-02-01',
        ])->assertCreated()
            ->assertJsonPath('data.client', 'Acme')
            ->assertJsonPath('data.start', '2026-01-01')
            ->assertJsonCount(10, 'data.stages');

        $id = $res->json('data.id');
        $this->assertDatabaseCount('project_stage_statuses', 10);
        $this->assertDatabaseHas('projects', ['id' => $id, 'client_name' => 'Acme', 'owner_id' => $admin->id]);

        $this->actingAs($admin)->getJson("/api/v1/projects/$id")->assertOk()->assertJsonPath('data.name', 'Alpha');
    }

    public function test_store_validation_and_staff_forbidden(): void
    {
        $admin = $this->userWithRole('Admin');
        $this->actingAs($admin)->postJson('/api/v1/projects', ['name' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors('client');

        $staff = $this->userWithRole('Staff');
        $this->actingAs($staff)->postJson('/api/v1/projects', ['name' => 'x', 'client' => 'y'])->assertForbidden();
    }

    public function test_update_and_destroy(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->withStages(StageStatus::NotSet)->create();

        $this->actingAs($admin)->patchJson("/api/v1/projects/{$project->id}", ['name' => 'Renamed'])
            ->assertOk()->assertJsonPath('data.name', 'Renamed');

        $this->actingAs($admin)->deleteJson("/api/v1/projects/{$project->id}")->assertNoContent();
        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
        $this->assertDatabaseCount('project_stage_statuses', 0);
        $this->actingAs($admin)->getJson("/api/v1/projects/{$project->id}")->assertNotFound();
    }

    public function test_index_filters_visibility_and_pagination(): void
    {
        $admin = $this->userWithRole('Admin');
        Project::factory()->withStages(StageStatus::Complete)->create(['name' => 'Done One']);
        Project::factory()->withStages(StageStatus::NotStarted)->create(['name' => 'Later']);

        $this->actingAs($admin)->getJson('/api/v1/projects?status=completed')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Done One');
        $this->actingAs($admin)->getJson('/api/v1/projects?search=later&sort=name&direction=desc')
            ->assertJsonCount(1, 'data');
        $this->actingAs($admin)->getJson('/api/v1/projects?per_page=101')->assertUnprocessable();
        $this->actingAs($admin)->getJson('/api/v1/projects?per_page=1')->assertJsonPath('meta.total', 2);

        $staff = $this->userWithRole('Staff');
        $this->actingAs($staff)->getJson('/api/v1/projects')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_user_options_list_active_users_only(): void
    {
        $admin = $this->userWithRole('Admin');
        User::factory()->create(['is_active' => false, 'name' => 'Gone']);

        $names = collect($this->actingAs($admin)->getJson('/api/v1/users')->assertOk()->json('data'))->pluck('name');
        $this->assertNotContains('Gone', $names->all());
        $this->assertContains($admin->name, $names->all());
    }
}
