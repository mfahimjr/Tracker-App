<?php

namespace Tests\Feature;

use App\Models\Project;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederPropertiesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Feature: tracker-2-foundation, Property 19: Seeded stage order
     *
     * For every seeded project the StageStatus rank never increases from stage 0 to 9.
     *
     * Validates: Requirements 13.4
     */
    public function test_seeded_stage_rank_never_increases_along_the_lifecycle(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(DemoSeeder::class);

        $projects = Project::with('stageStatuses')->get();
        $this->assertNotEmpty($projects);

        foreach ($projects as $project) {
            $ranks = $project->stageStatuses
                ->sortBy(fn ($s) => $s->stage->value)
                ->map(fn ($s) => $s->status->rank())
                ->values();

            $this->assertCount(10, $ranks, "Project {$project->id} must have 10 stage statuses");

            for ($i = 1; $i < 10; $i++) {
                $this->assertLessThanOrEqual(
                    $ranks[$i - 1],
                    $ranks[$i],
                    "Project {$project->id}: rank rose between stage ".($i - 1)." and {$i}"
                );
            }
        }
    }
}
