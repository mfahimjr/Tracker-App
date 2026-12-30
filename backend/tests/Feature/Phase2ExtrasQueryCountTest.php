<?php

namespace Tests\Feature;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

// tracker-2-phase2-extras, requirement 8.3: constant query counts as rows grow.
class Phase2ExtrasQueryCountTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    private function queries(User $user, string $url): int
    {
        $this->actingAs($user)->getJson($url)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->getJson($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_project_list_task_list_and_activity_do_not_grow_with_rows(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->withStages(StageStatus::InProgress)->create();
        Task::factory()->count(2)->create(['project_id' => $project->id]);
        Project::factory()->withStages(StageStatus::InProgress)->create();

        $urls = ['/api/v1/projects?per_page=100', "/api/v1/projects/{$project->id}/tasks", "/api/v1/projects/{$project->id}/activity?per_page=100"];
        $small = array_map(fn ($u) => $this->queries($admin, $u), $urls);

        for ($i = 0; $i < 12; $i++) {
            $p = Project::factory()->withStages(StageStatus::InProgress)->create();
            $p->members()->attach(User::factory()->count(2)->create()->pluck('id'));
            Task::factory()->count(3)->create(['project_id' => $p->id]);
        }
        Task::factory()->count(10)->create(['project_id' => $project->id]);
        $large = array_map(fn ($u) => $this->queries($admin, $u), $urls);

        $this->assertSame($small, $large);
    }

    public function test_members_and_project_detail_do_not_grow_with_team_size(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->withStages()->create();
        $project->members()->attach(User::factory()->count(1)->create()->pluck('id'));
        // One task first: eager loading is skipped entirely for an empty relation.
        Task::factory()->create(['project_id' => $project->id]);
        $count = fn () => $this->queries($admin, "/api/v1/projects/{$project->id}");

        $small = $count();
        $project->members()->attach(User::factory()->count(8)->create()->pluck('id'));
        Task::factory()->count(8)->create(['project_id' => $project->id]);

        $this->assertSame($small, $count());
    }
}
