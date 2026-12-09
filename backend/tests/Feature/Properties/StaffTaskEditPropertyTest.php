<?php

namespace Tests\Feature\Properties;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class StaffTaskEditPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-foundation, Property 11: Staff may change only their own tasks
     *
     * For a Staff user, a project they can view and a task in it, PATCH succeeds if and
     * only if the task owner is that user. A denied update returns 403 and leaves the task unchanged.
     *
     * Validates: Requirements 9.5
     */
    public function test_staff_may_change_only_their_own_tasks(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);

        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $staff = User::factory()->create(['is_active' => true]);
                $staff->assignRole('Staff');
                $other = User::factory()->create(['is_active' => true]);
                $other->assignRole('Staff');

                // The project is visible to the Staff user as owner or as member.
                $project = Project::factory()->create(['owner_id' => $rng->getInt(0, 1) === 0 ? $staff->id : $other->id]);
                if ($project->owner_id !== $staff->id) {
                    $project->members()->sync([$staff->id]);
                }

                $isOwn = $rng->getInt(0, 1) === 1;
                $task = Task::factory()->create([
                    'project_id' => $project->id,
                    'owner_id' => $isOwn ? $staff->id : $other->id,
                    'text' => 'original '.$i,
                ]);
                $before = $task->fresh()->getAttributes();

                $payload = match ($rng->getInt(0, 2)) {
                    0 => ['text' => 'changed '.$rng->getInt(1, 100000)],
                    1 => ['done' => true],
                    default => ['priority' => ['Low', 'Medium', 'High'][$rng->getInt(0, 2)]],
                };

                $response = $this->actingAs($staff)->patchJson("/api/v1/tasks/{$task->id}", $payload);

                if ($isOwn) {
                    $response->assertOk();
                } else {
                    $response->assertForbidden();
                    $this->assertSame($before, $task->fresh()->getAttributes(), 'denied update must leave the task unchanged');
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 11 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }
}
