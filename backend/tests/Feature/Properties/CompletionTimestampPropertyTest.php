<?php

namespace Tests\Feature\Properties;

use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class CompletionTimestampPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-foundation, Property 9: Completion timestamp matches completion state
     *
     * For random sequences of done true/false updates on a task, after each update
     * completed_at is non-null if and only if the task is complete.
     *
     * Validates: Requirements 8.4, 8.5
     */
    public function test_completion_timestamp_matches_completion_state(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('Admin');
        $i = 0;
        $step = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $task = Task::factory()->create([
                    'completed_at' => $rng->getInt(0, 1) ? now()->subDays($rng->getInt(1, 30)) : null,
                ]);

                $length = $rng->getInt(1, 8);
                for ($step = 0; $step < $length; $step++) {
                    $done = $rng->getInt(0, 1) === 1;

                    $this->actingAs($admin)->patchJson("/api/v1/tasks/{$task->id}", ['done' => $done])
                        ->assertOk()
                        ->assertJsonPath('data.done', $done);

                    $stored = $task->refresh()->completed_at;
                    $this->assertSame($done, $stored !== null, 'completed_at non-null iff done');
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 9 failed at iteration $i, step $step with seed $seed: ".$e->getMessage());
        }
    }
}
