<?php

namespace Tests\Feature\Properties;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AnalyticsScopePropertyTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Feature: tracker-2-phase2-extras, Property 5: Analytics scope and arithmetic
     *
     * Each series counts only visible records, the on-time rate equals on-time completions divided by
     * completions, and Staff see no other users' workload.
     *
     * Validates: Requirements 6.2, 6.4
     */
    public function test_series_match_a_direct_count_of_visible_records(): void
    {
        mt_srand(20261211);
        Carbon::setTestNow('2026-12-15 09:00:00');
        $admin = $this->userWithRole('Admin');
        $staff = [$this->userWithRole('Staff'), $this->userWithRole('Staff'), $this->userWithRole('Staff')];
        $complete = array_fill(0, 10, StageStatus::Complete);
        $projects = [];

        for ($i = 0; $i < 14; $i++) {
            $done = mt_rand(0, 2) === 0;
            $project = Project::factory()->withStages($done ? $complete : [0 => StageStatus::Complete, mt_rand(1, 4) => StageStatus::InProgress])
                ->create(['owner_id' => $staff[mt_rand(0, 2)]->id, 'deadline' => date('Y-m-d', strtotime('2026-12-15 '.mt_rand(-20, 20).' days'))]);
            if (mt_rand(0, 2) === 0) {
                $project->members()->attach($staff[mt_rand(0, 2)]->id);
            }
            for ($t = 0; $t < mt_rand(0, 4); $t++) {
                Task::factory()->create([
                    'project_id' => $project->id,
                    'owner_id' => $staff[mt_rand(0, 2)]->id,
                    'completed_at' => mt_rand(0, 1) ? date('Y-m-d H:i:s', strtotime('2026-12-15 -'.mt_rand(0, 40).' days')) : null,
                    'due_date' => date('Y-m-d', strtotime('2026-12-15 '.mt_rand(-10, 10).' days')),
                ]);
            }
            $projects[] = $project->refresh();
        }

        foreach ([$admin, ...$staff] as $viewer) {
            $visible = collect($projects)->filter(fn (Project $p) => $viewer->is($admin) || $p->owner_id === $viewer->id || $p->members->contains('id', $viewer->id));
            $data = $this->actingAs($viewer)->getJson('/api/v1/dashboard/analytics?range=90d')->assertOk()->json('data');

            $completed = $visible->filter(fn (Project $p) => $p->stageStatuses->isNotEmpty() && $p->stageStatuses->every(fn ($s) => $s->status === StageStatus::Complete));
            $this->assertSame($visible->count() - $completed->count(), array_sum(array_column($data['stage_bottlenecks'], 'count')));
            $this->assertSame($completed->count(), array_sum(array_column($data['projects_completed'], 'count')));
            $onTime = $completed->filter(fn (Project $p) => $p->deadline->toDateString() >= '2026-12-15')->count();
            $expected = $completed->isEmpty() ? null : round($onTime / $completed->count() * 100, 1);
            $this->assertEquals($expected, $data['on_time_rate']);

            $visibleIds = $visible->pluck('id');
            $doneTasks = Task::whereIn('project_id', $visibleIds)->whereNotNull('completed_at')->where('completed_at', '>=', Carbon::parse('2026-09-17', 'Asia/Kuala_Lumpur')->utc())->count();
            $this->assertSame($doneTasks, array_sum(array_column($data['tasks_completed'], 'count')));

            $open = Task::whereIn('project_id', $visibleIds)->whereNull('completed_at')->whereNotNull('owner_id')
                ->when(! $viewer->is($admin), fn ($q) => $q->where('owner_id', $viewer->id))->count();
            $this->assertSame($open, array_sum(array_column($data['workload'], 'open')));
            if (! $viewer->is($admin)) {
                $this->assertSame([], array_values(array_diff(array_column($data['workload'], 'user_id'), [$viewer->id])));
            }
        }
    }
}
