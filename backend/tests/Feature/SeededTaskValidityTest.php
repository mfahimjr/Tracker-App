<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeededTaskValidityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Feature: tracker-2-foundation, Property 20: Seeded task validity
     *
     * Validates: Requirements 13.3, 13.6
     */
    public function test_every_seeded_task_is_valid(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(DemoSeeder::class);

        $projects = Project::all()->keyBy('id');
        $userIds = User::pluck('id')->flip();
        $members = DB::table('project_members')->get()
            ->groupBy('project_id')
            ->map(fn ($rows) => $rows->pluck('user_id')->flip());

        $tasks = Task::all();
        $this->assertCount(300, $tasks);

        foreach ($tasks as $task) {
            $label = "task {$task->id}";

            $project = $projects->get($task->project_id);
            $this->assertNotNull($project, "$label: project exists");

            $this->assertTrue($userIds->has($task->owner_id), "$label: owner is a seeded user");
            $this->assertTrue(
                $members->get($project->id, collect())->has($task->owner_id),
                "$label: owner is a project member",
            );

            $start = $project->start_date->toDateString();
            $this->assertGreaterThanOrEqual($start, $task->due_date->toDateString(), "$label: due date not before project start");

            $this->assertSame($task->is_done, $task->completed_at !== null, "$label: completed_at non-null iff complete");
            if ($task->completed_at !== null) {
                $this->assertGreaterThanOrEqual(
                    $start,
                    $task->completed_at->copy()->utc()->toDateString(),
                    "$label: completed_at not before project start",
                );
            }
        }
    }
}
