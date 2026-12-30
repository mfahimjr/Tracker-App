<?php

namespace Tests\Feature\Properties;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class CalendarRangePropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-foundation, Property 18: Calendar range
     *
     * Every returned event date lies within [from, to] inclusive. Every project start,
     * project deadline and task due date of a visible project inside the range appears
     * exactly once, and nothing else is returned.
     *
     * Validates: Requirements 12.2
     */
    public function test_calendar_returns_exactly_the_in_range_events_of_visible_projects(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('Admin');
        $staff = User::factory()->create(['is_active' => true]);
        $staff->assignRole('Staff');

        $base = CarbonImmutable::parse('2026-01-01');
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                Task::query()->delete();
                Project::query()->delete();

                $span = $rng->getInt(0, 100);
                $from = $base->addDays($rng->getInt(0, 30));
                $to = $from->addDays($span);
                $day = fn (int $offset): string => $from->addDays($offset)->toDateString();
                // Dates reach 5 days outside the range so boundary days are hit often.
                $pick = fn (): string => $day($rng->getInt(-5, $span + 5));

                $expected = ['admin' => [], 'staff' => []];

                $projectCount = $rng->getInt(0, 6);
                for ($p = 0; $p < $projectCount; $p++) {
                    $staffCanView = $rng->getInt(0, 1) === 1;
                    $project = Project::factory()->create([
                        'owner_id' => $staffCanView ? $staff->id : $admin->id,
                        'start_date' => $pick(),
                        'deadline' => $pick(),
                    ]);

                    $events = [
                        'project_start-'.$project->id.'|'.$project->start_date->toDateString(),
                        'project_deadline-'.$project->id.'|'.$project->deadline->toDateString(),
                    ];

                    $taskCount = $rng->getInt(0, 4);
                    for ($t = 0; $t < $taskCount; $t++) {
                        $task = Task::factory()->create(['project_id' => $project->id, 'due_date' => $pick()]);
                        $events[] = 'task_due-'.$task->id.'|'.$task->due_date->toDateString();
                    }

                    $inRange = array_values(array_filter(
                        $events,
                        fn (string $e) => explode('|', $e)[1] >= $from->toDateString()
                            && explode('|', $e)[1] <= $to->toDateString(),
                    ));

                    array_push($expected['admin'], ...$inRange);
                    if ($staffCanView) {
                        array_push($expected['staff'], ...$inRange);
                    }
                }

                foreach (['admin' => $admin, 'staff' => $staff] as $key => $viewer) {
                    $data = $this->actingAs($viewer)
                        ->getJson('/api/v1/calendar?from='.$from->toDateString().'&to='.$to->toDateString())
                        ->assertOk()->json('data');

                    foreach ($data as $event) {
                        $this->assertGreaterThanOrEqual($from->toDateString(), $event['date']);
                        $this->assertLessThanOrEqual($to->toDateString(), $event['date']);
                    }

                    $actual = array_map(fn (array $e) => $e['id'].'|'.$e['date'], $data);
                    $want = $expected[$key];
                    sort($actual);
                    sort($want);
                    $this->assertSame($want, $actual, "$key events match exactly once each");
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 18 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }
}
