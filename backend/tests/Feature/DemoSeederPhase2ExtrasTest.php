<?php

namespace Tests\Feature;

use App\Models\ProjectStageStatus;
use App\Models\TaskComment;
use App\Models\TaskSubtask;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// tracker-2-phase2-extras, task 12.1: synthetic subtasks, comments and a 12-month completion trend.
class DemoSeederPhase2ExtrasTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_subtasks_comments_and_spreads_completions_over_the_year(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertGreaterThan(0, TaskSubtask::count());
        $this->assertGreaterThan(0, TaskComment::count());
        $this->assertSame(0, TaskComment::whereNull('user_id')->count());

        $months = ProjectStageStatus::query()->where('status', 'Complete')->get()
            ->groupBy('project_id')
            ->map(fn ($rows) => $rows->max('updated_at')->format('Y-m'))
            ->unique();
        $this->assertGreaterThanOrEqual(4, $months->count());
    }
}
