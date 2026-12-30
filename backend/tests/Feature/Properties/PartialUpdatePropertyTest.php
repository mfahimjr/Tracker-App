<?php

namespace Tests\Feature\Properties;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class PartialUpdatePropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /** Request field => projects column. */
    private const COLUMNS = [
        'name' => 'name',
        'client' => 'client_name',
        'description' => 'description',
        'owner_id' => 'owner_id',
        'start' => 'start_date',
        'deadline' => 'deadline',
    ];

    /**
     * Feature: tracker-2-foundation, Property 6: Partial update changes only supplied fields
     *
     * For random projects and a random non-empty subset of updatable fields with valid values,
     * PATCH changes exactly those fields and leaves every other field, the stage statuses
     * and the tasks unchanged.
     *
     * Validates: Requirements 7.5
     */
    public function test_partial_update_changes_only_supplied_fields(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('Admin');
        $users = User::factory()->count(6)->create(['is_active' => true]);
        $userIds = $users->pluck('id')->all();
        $statuses = StageStatus::cases();
        $fields = [...array_keys(self::COLUMNS), 'member_ids'];
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $stageStatuses = [];
                for ($s = 0; $s < 10; $s++) {
                    $stageStatuses[$s] = $statuses[$rng->getInt(0, count($statuses) - 1)];
                }
                $project = Project::factory()->withStages($stageStatuses)->create([
                    'owner_id' => $userIds[$rng->getInt(0, 5)],
                    'description' => $rng->getInt(0, 1) ? 'Desc '.$rng->getInt(1, 9999) : null,
                    'start_date' => '2030-01-10',
                    'deadline' => '2030-06-10',
                ]);
                $project->members()->attach(array_slice($rng->shuffleArray($userIds), 0, $rng->getInt(0, 4)));
                Task::factory()->count($rng->getInt(0, 4))->create([
                    'project_id' => $project->id,
                    'owner_id' => $userIds[$rng->getInt(0, 5)],
                ]);

                $before = $this->snapshot($project->id);
                $payload = $this->randomPayload($rng, $fields, $userIds);

                $this->actingAs($admin)->patchJson("/api/v1/projects/{$project->id}", $payload)->assertOk();

                $after = $this->snapshot($project->id);

                $expectedRow = $before['row'];
                foreach (self::COLUMNS as $field => $column) {
                    if (array_key_exists($field, $payload)) {
                        $expectedRow[$column] = $payload[$field];
                    }
                }
                $this->assertSame($this->normalise($expectedRow), $this->normalise($after['row']), 'project columns');
                $this->assertSame(
                    array_key_exists('member_ids', $payload) ? $this->sorted($payload['member_ids']) : $before['members'],
                    $after['members'],
                    'members',
                );
                $this->assertSame($before['stages'], $after['stages'], 'stage statuses');
                $this->assertSame($before['tasks'], $after['tasks'], 'tasks');
            }
        } catch (Throwable $e) {
            $this->fail("Property 6 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * @param  array<int, string>  $fields
     * @param  array<int, int>  $userIds
     * @return array<string, mixed>
     */
    private function randomPayload(Randomizer $rng, array $fields, array $userIds): array
    {
        do {
            $chosen = array_values(array_filter($fields, fn () => $rng->getInt(0, 1) === 1));
        } while ($chosen === []);

        // Stored dates are 2030-01-10 and 2030-06-10. Supplied dates keep the order valid.
        $day = fn (string $from, int $span) => date('Y-m-d', strtotime($from) + $rng->getInt(0, $span) * 86400);
        $payload = [];
        foreach ($chosen as $field) {
            $payload[$field] = match ($field) {
                'name' => 'Name '.$rng->getInt(1, 1_000_000),
                'client' => 'Client '.$rng->getInt(1, 1_000_000),
                'description' => $rng->getInt(0, 3) === 0 ? null : 'Desc '.$rng->getInt(1, 1_000_000),
                'owner_id' => $userIds[$rng->getInt(0, count($userIds) - 1)],
                'member_ids' => array_slice($rng->shuffleArray($userIds), 0, $rng->getInt(0, 5)),
                default => null,
            };
        }
        if (isset($payload['start']) || isset($payload['deadline']) || in_array('start', $chosen, true) || in_array('deadline', $chosen, true)) {
            $both = in_array('start', $chosen, true) && in_array('deadline', $chosen, true);
            if ($both) {
                $a = $day('2030-01-01', 360);
                $b = $day('2030-01-01', 360);
                [$payload['start'], $payload['deadline']] = $a <= $b ? [$a, $b] : [$b, $a];
            } elseif (in_array('start', $chosen, true)) {
                $payload['start'] = $day('2030-01-01', 160);
            } else {
                $payload['deadline'] = $day('2030-01-10', 350);
            }
        }

        return $payload;
    }

    /**
     * @return array{row: array<string, mixed>, members: array<int, int>, stages: array<int, array<string, mixed>>, tasks: array<int, array<string, mixed>>}
     */
    private function snapshot(int $projectId): array
    {
        $row = (array) DB::table('projects')->where('id', $projectId)->first();
        unset($row['updated_at']);

        return [
            'row' => $row,
            'members' => $this->sorted(DB::table('project_members')->where('project_id', $projectId)->pluck('user_id')->all()),
            'stages' => DB::table('project_stage_statuses')->where('project_id', $projectId)->orderBy('stage')
                ->get()->map(fn ($r) => (array) $r)->all(),
            'tasks' => DB::table('tasks')->where('project_id', $projectId)->orderBy('id')
                ->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalise(array $row): array
    {
        foreach (['start_date', 'deadline'] as $date) {
            if (isset($row[$date])) {
                $row[$date] = substr((string) $row[$date], 0, 10);
            }
        }
        $row['owner_id'] = (int) $row['owner_id'];
        unset($row['updated_at']);
        ksort($row);

        return $row;
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int, int>
     */
    private function sorted(array $ids): array
    {
        $ids = array_map('intval', $ids);
        sort($ids);

        return $ids;
    }
}
