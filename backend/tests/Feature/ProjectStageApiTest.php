<?php

namespace Tests\Feature;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectStageApiTest extends TestCase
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
        $project = Project::factory()->withStages()->create();

        $this->patchJson("/api/v1/projects/{$project->id}/stages/0", ['status' => 'Complete'])->assertUnauthorized();
    }

    public function test_manager_updates_one_stage_and_the_other_nine_stay_untouched(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->withStages(StageStatus::NotStarted)->create();

        $res = $this->actingAs($admin)
            ->patchJson("/api/v1/projects/{$project->id}/stages/3", ['status' => 'In progress'])
            ->assertOk()
            ->assertJsonCount(10, 'data.stages');

        $stages = $res->json('data.stages');
        $this->assertSame(range(0, 9), array_column($stages, 'index'));
        foreach ($stages as $stage) {
            $expected = $stage['index'] === 3 ? 'In progress' : 'Not started';
            $this->assertSame($expected, $stage['status']);
        }
        $this->assertDatabaseCount('project_stage_statuses', 10);
    }

    public function test_ceo_can_update_a_stage(): void
    {
        $ceo = $this->userWithRole('CEO');
        $project = Project::factory()->withStages()->create();

        $this->actingAs($ceo)->patchJson("/api/v1/projects/{$project->id}/stages/9", ['status' => 'Complete'])
            ->assertOk()->assertJsonPath('data.stages.9.status', 'Complete');
    }

    public function test_invalid_or_missing_status_is_unprocessable(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->withStages()->create();

        $this->actingAs($admin)->patchJson("/api/v1/projects/{$project->id}/stages/0", ['status' => 'Bogus'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->actingAs($admin)->patchJson("/api/v1/projects/{$project->id}/stages/0", [])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_staff_cannot_update_a_stage_even_on_their_own_project(): void
    {
        $staff = $this->userWithRole('Staff');
        $project = Project::factory()->withStages()->create(['owner_id' => $staff->id]);

        $this->actingAs($staff)->patchJson("/api/v1/projects/{$project->id}/stages/0", ['status' => 'Complete'])
            ->assertForbidden();
        $this->assertDatabaseMissing('project_stage_statuses', ['project_id' => $project->id, 'status' => 'Complete']);
    }

    public function test_unknown_project_or_out_of_range_stage_is_not_found(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->withStages()->create();

        $this->actingAs($admin)->patchJson('/api/v1/projects/999999/stages/0', ['status' => 'Complete'])->assertNotFound();
        $this->actingAs($admin)->patchJson("/api/v1/projects/{$project->id}/stages/10", ['status' => 'Complete'])->assertNotFound();
        $this->actingAs($admin)->patchJson("/api/v1/projects/{$project->id}/stages/abc", ['status' => 'Complete'])->assertNotFound();
    }
}
