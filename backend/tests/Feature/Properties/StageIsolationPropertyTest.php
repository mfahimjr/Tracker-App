<?php

namespace Tests\Feature\Properties;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class StageIsolationPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-foundation, Property 7: Stage update is isolated
     *
     * For a random project, stage 0-9 and status, PATCH sets that stage to the status
     * and leaves the other nine stage statuses unchanged.
     *
     * Validates: Requirements 7.7
     */
    public function test_stage_update_is_isolated(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('Admin');
        $statuses = StageStatus::cases();
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $initial = [];
                for ($s = 0; $s < 10; $s++) {
                    $initial[$s] = $statuses[$rng->getInt(0, count($statuses) - 1)];
                }
                $project = Project::factory()->withStages($initial)->create();
                $stage = $rng->getInt(0, 9);
                $status = $statuses[$rng->getInt(0, count($statuses) - 1)];

                $before = $this->stageMap($project->id);

                $this->actingAs($admin)
                    ->patchJson("/api/v1/projects/{$project->id}/stages/{$stage}", ['status' => $status->value])
                    ->assertOk();

                $expected = $before;
                $expected[$stage] = $status->value;
                $this->assertSame($expected, $this->stageMap($project->id), 'stored stage statuses');
            }
        } catch (Throwable $e) {
            $this->fail("Property 7 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * @return array<int, string>
     */
    private function stageMap(int $projectId): array
    {
        return DB::table('project_stage_statuses')->where('project_id', $projectId)
            ->orderBy('stage')->pluck('status', 'stage')->map(fn ($v) => (string) $v)->all();
    }
}
