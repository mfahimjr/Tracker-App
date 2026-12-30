<?php

namespace Tests\Feature\Properties;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class FilterSortPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    private const SORTS = ['name', 'client', 'code', 'start', 'deadline', 'created_at'];

    private const STATUSES = ['completed', 'on hold', 'overdue', 'upcoming', 'ongoing'];

    private const WORDS = ['Alpha', 'beta', 'Gamma', 'delta', 'Orbit', 'nova', 'Pixel', 'forge', '100%', 'a_b', 'Zeta', 'core'];

    /**
     * Feature: tracker-2-foundation, Property 5: Filtering and sorting match a reference model
     *
     * Random datasets and random combinations of search, derived status, stage, owner and
     * sort produce the same ids, in the same order, as an in-memory filter and sort of the
     * visible set. Ties follow the controller: the sort column, then id ascending (without a
     * sort, id descending). String comparison is byte order, matching SQLite's BINARY collation.
     *
     * Validates: Requirements 7.2
     */
    public function test_filtering_and_sorting_match_a_reference_model(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);
        $users = [];
        foreach (['CEO', 'Admin', 'Staff', 'Staff', 'Staff'] as $role) {
            $user = User::factory()->create(['is_active' => true]);
            $user->assignRole($role);
            $users[] = $user;
        }

        $iteration = -1;
        $query = [];
        try {
            for ($iteration = 0; $iteration < self::ITERATIONS; $iteration++) {
                DB::table('project_members')->delete();
                DB::table('project_stage_statuses')->delete();
                DB::table('projects')->delete();

                $today = now()->startOfDay();
                $rows = [];
                $count = $rng->getInt(0, 18);
                for ($n = 0; $n < $count; $n++) {
                    $owner = $users[$rng->getInt(0, count($users) - 1)];
                    $statuses = $this->randomStatuses($rng);
                    $project = Project::factory()->create([
                        'name' => $this->randomText($rng),
                        'client_name' => $this->randomText($rng),
                        'owner_id' => $owner->id,
                        'start_date' => $rng->getInt(0, 4) === 0 ? null : $this->dateOffset($today, $rng->getInt(-40, 40)),
                        'deadline' => $rng->getInt(0, 4) === 0 ? null : $this->dateOffset($today, $rng->getInt(-20, 20)),
                        'created_at' => '2026-01-0'.$rng->getInt(1, 4).' 10:00:00',
                    ]);
                    foreach ($statuses as $stage => $status) {
                        DB::table('project_stage_statuses')->insert([
                            'project_id' => $project->id, 'stage' => $stage, 'status' => $status->value,
                        ]);
                    }
                    $memberIds = [];
                    foreach ($users as $u) {
                        if ($rng->getInt(0, 3) === 0) {
                            $memberIds[] = $u->id;
                        }
                    }
                    $project->members()->sync($memberIds);

                    $rows[] = [
                        'id' => $project->id,
                        'code' => $project->fresh()->code,
                        'name' => $project->name,
                        'client' => $project->client_name,
                        'owner_id' => $owner->id,
                        'member_ids' => $memberIds,
                        'start' => $project->start_date?->toDateString(),
                        'deadline' => $project->deadline?->toDateString(),
                        'created_at' => $project->created_at->format('Y-m-d H:i:s'),
                        'statuses' => $statuses,
                    ];
                }

                $viewer = $users[$rng->getInt(0, count($users) - 1)];
                $query = $this->randomQuery($rng, $rows);

                $expected = $this->reference($rows, $viewer, $query, $today->toDateString());

                $params = $query + ['per_page' => 100];
                $response = $this->actingAs($viewer)
                    ->getJson('/api/v1/projects?'.http_build_query($params))
                    ->assertOk();

                $this->assertSame($expected, $response->json('data.*.id'), 'project ids and order');
            }
        } catch (Throwable $e) {
            $this->fail("Property 5 failed at iteration $iteration with seed $seed and query "
                .json_encode($query).': '.$e->getMessage());
        }
    }

    /**
     * @return array<int, StageStatus>
     */
    private function randomStatuses(Randomizer $rng): array
    {
        $all = StageStatus::cases();
        $mode = $rng->getInt(0, 5);
        $statuses = [];
        for ($stage = 0; $stage < 10; $stage++) {
            $statuses[$stage] = match ($mode) {
                0 => StageStatus::Complete,
                1 => $all[3 + $rng->getInt(0, 1)],
                2 => $stage < 4 ? StageStatus::Complete : ($stage === 4 ? StageStatus::InProgress : StageStatus::NotStarted),
                default => $all[$rng->getInt(0, 4)],
            };
        }

        return $statuses;
    }

    private function randomText(Randomizer $rng): string
    {
        $parts = [];
        for ($i = $rng->getInt(1, 3); $i > 0; $i--) {
            $parts[] = self::WORDS[$rng->getInt(0, count(self::WORDS) - 1)];
        }

        return implode(' ', $parts);
    }

    private function dateOffset(\DateTimeInterface $today, int $days): string
    {
        return Carbon::instance($today)->addDays($days)->toDateString();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, string|int>
     */
    private function randomQuery(Randomizer $rng, array $rows): array
    {
        $query = [];
        if ($rng->getInt(0, 2) === 0) {
            if ($rows !== [] && $rng->getInt(0, 3) > 0) {
                $row = $rows[$rng->getInt(0, count($rows) - 1)];
                $text = $rng->getInt(0, 1) === 0 ? $row['name'] : $row['client'];
                $start = $rng->getInt(0, strlen($text) - 1);
                $term = trim(substr($text, $start, $rng->getInt(1, strlen($text) - $start)));
                $term = $rng->getInt(0, 1) === 0 ? strtolower($term) : strtoupper($term);
            } else {
                $term = self::WORDS[$rng->getInt(0, count(self::WORDS) - 1)];
            }
            if ($term !== '') {
                $query['search'] = $term;
            }
        }
        if ($rng->getInt(0, 2) === 0) {
            $query['status'] = self::STATUSES[$rng->getInt(0, count(self::STATUSES) - 1)];
        }
        if ($rng->getInt(0, 2) === 0) {
            $query['stage'] = $rng->getInt(0, 9);
        }
        if ($rng->getInt(0, 5) === 0) {
            $query['owner'] = $rows !== [] ? $rows[$rng->getInt(0, count($rows) - 1)]['owner_id'] : 1;
        }
        if ($rng->getInt(0, 3) > 0) {
            $query['sort'] = self::SORTS[$rng->getInt(0, count(self::SORTS) - 1)];
            if ($rng->getInt(0, 3) > 0) {
                $query['direction'] = $rng->getInt(0, 1) === 0 ? 'asc' : 'desc';
            }
        }

        return $query;
    }

    /**
     * Independent model of the list endpoint. Returns project ids in order.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, string|int>  $query
     * @return array<int, int>
     */
    private function reference(array $rows, User $viewer, array $query, string $today): array
    {
        $privileged = $viewer->hasAnyRole(['CEO', 'Admin']);

        $rows = array_values(array_filter($rows, function (array $row) use ($viewer, $privileged, $query, $today) {
            if (! $privileged && $row['owner_id'] !== $viewer->id && ! in_array($viewer->id, $row['member_ids'], true)) {
                return false;
            }
            if (isset($query['search'])
                && ! str_contains(strtolower($row['name']), strtolower($query['search']))
                && ! str_contains(strtolower($row['client']), strtolower($query['search']))) {
                return false;
            }
            if (isset($query['status']) && $this->derivedStatus($row, $today) !== $query['status']) {
                return false;
            }
            if (isset($query['stage']) && $this->currentStage($row['statuses']) !== $query['stage']) {
                return false;
            }
            if (isset($query['owner']) && $row['owner_id'] !== $query['owner']) {
                return false;
            }

            return true;
        }));

        $sort = $query['sort'] ?? null;
        $desc = ($query['direction'] ?? 'asc') === 'desc';
        $column = ['name' => 'name', 'client' => 'client', 'code' => 'code', 'start' => 'start',
            'deadline' => 'deadline', 'created_at' => 'created_at'][$sort] ?? null;

        usort($rows, function (array $a, array $b) use ($column, $desc) {
            if ($column === null) {
                return $b['id'] <=> $a['id'];
            }
            // Nulls sort first ascending and last descending.
            $cmp = match (true) {
                $a[$column] === $b[$column] => 0,
                $a[$column] === null => -1,
                $b[$column] === null => 1,
                default => strcmp($a[$column], $b[$column]),
            };
            if ($cmp !== 0) {
                return $desc ? -$cmp : $cmp;
            }

            return $a['id'] <=> $b['id'];
        });

        return array_column($rows, 'id');
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function derivedStatus(array $row, string $today): string
    {
        $statuses = $row['statuses'];
        $only = fn (array $set) => count(array_filter($statuses, fn ($s) => ! in_array($s, $set, true))) === 0;
        $has = fn (StageStatus $s) => in_array($s, $statuses, true);
        $past = $row['deadline'] !== null && $row['deadline'] < $today;

        return match (true) {
            $only([StageStatus::Complete]) => 'completed',
            $has(StageStatus::OnHold) => 'on hold',
            $past => 'overdue',
            $only([StageStatus::NotStarted, StageStatus::NotSet]) => 'upcoming',
            default => 'ongoing',
        };
    }

    /**
     * First In progress or On hold stage, otherwise the first Not started stage.
     *
     * @param  array<int, StageStatus>  $statuses
     */
    private function currentStage(array $statuses): ?int
    {
        foreach ($statuses as $stage => $status) {
            if ($status === StageStatus::InProgress || $status === StageStatus::OnHold) {
                return $stage;
            }
        }
        foreach ($statuses as $stage => $status) {
            if ($status === StageStatus::NotStarted) {
                return $stage;
            }
        }

        return null;
    }
}
