<?php

namespace Tests\Feature\Properties;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DashboardCache;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class DashboardSummaryPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-foundation, Property 17: Dashboard summary matches a reference model
     *
     * For random datasets and users, the summary counts equal an independent in-memory model
     * over the projects the user can view. active + completed + on_hold + upcoming == total.
     * An empty dataset yields all zeros.
     *
     * Validates: Requirements 12.1, 12.9, 12.10
     */
    public function test_dashboard_summary_matches_reference_model(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);

        $all = StageStatus::cases();
        $today = now()->startOfDay();
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                Task::query()->delete();
                Project::query()->delete();
                User::query()->delete();

                $users = [];
                foreach (['CEO', 'Admin', 'Staff', 'Staff'] as $role) {
                    $user = User::factory()->create(['is_active' => true]);
                    $user->assignRole($role);
                    $users[] = [$user, $role];
                }

                // Model rows: [project id, owner id, member ids, stage statuses, deadline, tasks]
                $model = [];
                $projectCount = $i === 0 ? 0 : $rng->getInt(0, 7);
                for ($p = 0; $p < $projectCount; $p++) {
                    $owner = $users[$rng->getInt(0, 3)][0];
                    $uniform = $rng->getInt(0, 2) === 0 ? $all[$rng->getInt(0, 4)] : null;
                    $statuses = [];
                    foreach (range(0, 9) as $stage) {
                        $statuses[$stage] = $uniform ?? $all[$rng->getInt(0, 4)];
                    }
                    $deadline = $today->copy()->addDays($rng->getInt(-30, 30));

                    $project = Project::factory()->withStages($statuses)->create([
                        'owner_id' => $owner->id,
                        'deadline' => $deadline->toDateString(),
                    ]);

                    $memberIds = [];
                    foreach ($users as [$candidate]) {
                        if ($rng->getInt(0, 3) === 0) {
                            $memberIds[] = $candidate->id;
                        }
                    }
                    $project->members()->sync($memberIds);

                    $tasks = [];
                    for ($t = 0, $n = $rng->getInt(0, 4); $t < $n; $t++) {
                        $done = $rng->getInt(0, 1) === 1;
                        $due = $rng->getInt(0, 3) === 0 ? null : $today->copy()->addDays($rng->getInt(-10, 10));
                        Task::factory()->create([
                            'project_id' => $project->id,
                            'completed_at' => $done ? now() : null,
                            'due_date' => $due?->toDateString(),
                        ]);
                        $tasks[] = [$done, $due];
                    }

                    $model[] = [$project->id, $owner->id, $memberIds, $statuses, $deadline, $tasks];
                }

                foreach ($users as [$viewer, $role]) {
                    DashboardCache::flush();

                    $visible = array_filter($model, fn ($row) => in_array($role, ['CEO', 'Admin'], true)
                        || $row[1] === $viewer->id
                        || in_array($viewer->id, $row[2], true));

                    $expected = $this->reference($visible, $today);

                    $data = $this->actingAs($viewer)->getJson('/api/v1/dashboard/summary')
                        ->assertOk()->json('data');

                    $this->assertSame($expected['projects'], $data['projects'], 'project counts');
                    $this->assertSame($expected['tasks'], $data['tasks'], 'task counts');

                    $p = $data['projects'];
                    $this->assertSame(
                        $p['total'],
                        $p['active'] + $p['completed'] + $p['on_hold'] + $p['upcoming'],
                        'buckets sum to total',
                    );

                    if ($visible === []) {
                        $this->assertSame(
                            ['total' => 0, 'active' => 0, 'completed' => 0, 'overdue' => 0, 'on_hold' => 0, 'upcoming' => 0],
                            $p,
                        );
                        $this->assertSame(['pending' => 0, 'completed' => 0, 'overdue' => 0], $data['tasks']);
                    }
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 17 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * @param  array<int, array>  $rows
     * @return array{projects: array<string, int>, tasks: array<string, int>}
     */
    private function reference(array $rows, Carbon $today): array
    {
        $p = ['total' => 0, 'active' => 0, 'completed' => 0, 'overdue' => 0, 'on_hold' => 0, 'upcoming' => 0];
        $t = ['pending' => 0, 'completed' => 0, 'overdue' => 0];

        foreach ($rows as [, , , $statuses, $deadline, $tasks]) {
            $p['total']++;

            $completed = count(array_filter($statuses, fn ($s) => $s !== StageStatus::Complete)) === 0;
            $hold = in_array(StageStatus::OnHold, $statuses, true);
            $started = in_array(StageStatus::Complete, $statuses, true)
                || in_array(StageStatus::InProgress, $statuses, true);

            $bucket = $completed ? 'completed' : ($hold ? 'on_hold' : ($started ? 'active' : 'upcoming'));
            $p[$bucket]++;

            if (! $completed && $bucket !== 'upcoming' && $deadline->lt($today)) {
                $p['overdue']++;
            }

            foreach ($tasks as [$done, $due]) {
                $done ? $t['completed']++ : $t['pending']++;
                if (! $done && $due !== null && $due->lt($today)) {
                    $t['overdue']++;
                }
            }
        }

        return ['projects' => $p, 'tasks' => $t];
    }
}
