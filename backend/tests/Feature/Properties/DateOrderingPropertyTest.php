<?php

namespace Tests\Feature\Properties;

use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class DateOrderingPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-foundation, Property 8: Date ordering
     *
     * For random start/deadline pairs, including PATCH requests that supply only one of them,
     * the request succeeds iff the resulting start is on or before the resulting deadline.
     * A rejected PATCH leaves the stored project unchanged.
     *
     * Validates: Requirements 7.10
     */
    public function test_patch_succeeds_iff_resulting_start_not_after_deadline(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));
        $admin = $this->admin();
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $storedStart = $this->maybeDay($rng);
                $storedDeadline = $this->maybeDay($rng);
                $project = Project::factory()->create(['start_date' => $storedStart, 'deadline' => $storedDeadline]);

                $payload = [];
                $mode = $rng->getInt(0, 2);
                if ($mode !== 1) {
                    $payload['start'] = $this->maybeDay($rng);
                }
                if ($mode !== 0) {
                    $payload['deadline'] = $this->maybeDay($rng);
                }

                $start = array_key_exists('start', $payload) ? $payload['start'] : $storedStart;
                $deadline = array_key_exists('deadline', $payload) ? $payload['deadline'] : $storedDeadline;
                $valid = $start === null || $deadline === null || $start <= $deadline;

                $before = $this->row($project->id);
                $response = $this->actingAs($admin)->patchJson("/api/v1/projects/{$project->id}", $payload);

                if ($valid) {
                    $response->assertOk();
                    $after = $this->row($project->id);
                    $this->assertSame($start, $after['start_date'], 'start stored');
                    $this->assertSame($deadline, $after['deadline'], 'deadline stored');
                } else {
                    $response->assertUnprocessable();
                    $this->assertSame($before, $this->row($project->id), 'rejected PATCH changed the project');
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 8 (PATCH) failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * Feature: tracker-2-foundation, Property 8: Date ordering
     *
     * POST with a random start/deadline pair succeeds iff start <= deadline (or either is absent);
     * a rejected POST creates no project.
     *
     * Validates: Requirements 7.10
     */
    public function test_post_succeeds_iff_start_not_after_deadline(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));
        $admin = $this->admin();
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $payload = ['name' => 'P'.$i, 'client' => 'C'];
                $start = null;
                $deadline = null;
                if ($rng->getInt(0, 4) > 0) {
                    $start = $this->maybeDay($rng);
                    $payload['start'] = $start;
                }
                if ($rng->getInt(0, 4) > 0) {
                    $deadline = $this->maybeDay($rng);
                    $payload['deadline'] = $deadline;
                }

                $valid = $start === null || $deadline === null || $start <= $deadline;
                $count = Project::count();
                $response = $this->actingAs($admin)->postJson('/api/v1/projects', $payload);

                if ($valid) {
                    $response->assertCreated();
                    $row = $this->row($response->json('data.id'));
                    $this->assertSame($start, $row['start_date'], 'start stored');
                    $this->assertSame($deadline, $row['deadline'], 'deadline stored');
                } else {
                    $response->assertUnprocessable();
                    $this->assertSame($count, Project::count(), 'rejected POST created a project');
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 8 (POST) failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    private function admin(): User
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('Admin');

        return $admin;
    }

    /** A date in a small window so equal and reversed pairs occur often; null about 1 time in 6. */
    private function maybeDay(Randomizer $rng): ?string
    {
        if ($rng->getInt(0, 5) === 0) {
            return null;
        }

        return date('Y-m-d', strtotime('2030-01-01') + $rng->getInt(0, 6) * 86400);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $projectId): array
    {
        $row = (array) DB::table('projects')->where('id', $projectId)->first();
        foreach (['start_date', 'deadline'] as $date) {
            if ($row[$date] !== null) {
                $row[$date] = substr((string) $row[$date], 0, 10);
            }
        }
        unset($row['updated_at']);

        return $row;
    }
}
