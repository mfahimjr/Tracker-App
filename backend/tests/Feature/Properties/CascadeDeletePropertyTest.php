<?php

namespace Tests\Feature\Properties;

use App\Enums\LifecycleStage;
use App\Models\Project;
use App\Models\ProjectStageStatus;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class CascadeDeletePropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-foundation, Property 3: Deleting a project removes its dependants
     *
     * For random projects with random tasks, stage rows and members, DELETE leaves no stage,
     * task or membership rows for the deleted project and leaves every other project's rows unchanged.
     *
     * Validates: Requirements 6.6
     */
    public function test_deleting_a_project_removes_its_dependants(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('Admin');
        $users = User::factory()->count(5)->create(['is_active' => true]);

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $projects = [];
                $count = $rng->getInt(2, 4);
                for ($p = 0; $p < $count; $p++) {
                    $project = Project::factory()->create(['owner_id' => $users[$rng->getInt(0, 4)]->id]);

                    $stageCount = $rng->getInt(0, 10);
                    foreach (array_slice(LifecycleStage::ordered(), 0, $stageCount) as $stage) {
                        ProjectStageStatus::factory()->create(['project_id' => $project->id, 'stage' => $stage]);
                    }

                    $memberIds = array_slice($rng->shuffleArray($users->pluck('id')->all()), 0, $rng->getInt(0, 5));
                    $project->members()->attach($memberIds);

                    Task::factory()->count($rng->getInt(0, 5))->create([
                        'project_id' => $project->id,
                        'owner_id' => $users[$rng->getInt(0, 4)]->id,
                    ]);

                    $projects[] = $project;
                }

                $victim = $projects[$rng->getInt(0, $count - 1)];
                $others = array_values(array_filter($projects, fn (Project $p) => $p->id !== $victim->id));
                $before = array_map(fn (Project $p) => $this->snapshot($p->id), $others);

                $this->actingAs($admin)->deleteJson("/api/v1/projects/{$victim->id}")->assertNoContent();

                $this->assertDatabaseMissing('projects', ['id' => $victim->id]);
                foreach (['project_stage_statuses', 'tasks', 'project_members'] as $table) {
                    $this->assertSame(0, DB::table($table)->where('project_id', $victim->id)->count(), "$table rows remain");
                }
                $this->assertSame($before, array_map(fn (Project $p) => $this->snapshot($p->id), $others), 'other projects changed');

                // Reset for the next iteration, keeping the users.
                DB::table('projects')->delete();
            }
        } catch (Throwable $e) {
            $this->fail("Property 3 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /** @return array<string, array<int, mixed>> */
    private function snapshot(int $projectId): array
    {
        $rows = fn (string $table, string $order) => DB::table($table)
            ->where('project_id', $projectId)->orderBy($order)->get()
            ->map(fn ($r) => (array) $r)->all();

        return [
            'project' => [(array) DB::table('projects')->find($projectId)],
            'stages' => $rows('project_stage_statuses', 'stage'),
            'tasks' => $rows('tasks', 'id'),
            'members' => $rows('project_members', 'user_id'),
        ];
    }
}
