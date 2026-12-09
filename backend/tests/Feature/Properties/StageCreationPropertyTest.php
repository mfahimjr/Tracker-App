<?php

namespace Tests\Feature\Properties;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class StageCreationPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-foundation, Property 2: Every created project has ten ordered stage statuses
     *
     * For random valid payloads, with or without supplied stages, POST creates exactly ten
     * stage rows 0..9 in order. Each status is the supplied value or Not set, and show
     * returns them in the same order.
     *
     * Validates: Requirements 6.2, 6.5, 7.3
     */
    public function test_every_created_project_has_ten_ordered_stage_statuses(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('Admin');

        $statuses = array_map(fn (StageStatus $s) => $s->value, StageStatus::cases());

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $payload = [
                    'name' => 'Project '.$rng->getInt(1, 1_000_000),
                    'client' => 'Client '.$rng->getInt(1, 1_000_000),
                ];

                $supplied = null;
                if ($rng->getInt(0, 1) === 1) {
                    $supplied = [];
                    foreach (LifecycleStage::ordered() as $stage) {
                        $supplied[] = $statuses[$rng->getInt(0, count($statuses) - 1)];
                    }
                    $payload['stages'] = $supplied;
                }

                $created = $this->actingAs($admin)->postJson('/api/v1/projects', $payload)->assertCreated();
                $id = $created->json('data.id');

                $rows = \DB::table('project_stage_statuses')
                    ->where('project_id', $id)->orderBy('stage')->get();
                $this->assertCount(10, $rows, 'ten stage rows');
                $this->assertSame(range(0, 9), $rows->pluck('stage')->map(fn ($s) => (int) $s)->all());

                $expected = $supplied ?? array_fill(0, 10, StageStatus::NotSet->value);
                $this->assertSame($expected, $rows->pluck('status')->all(), 'stored statuses');

                $shown = $this->actingAs($admin)->getJson("/api/v1/projects/$id")->assertOk();
                foreach ([$created, $shown] as $response) {
                    $stages = $response->json('data.stages');
                    $this->assertCount(10, $stages);
                    $this->assertSame(range(0, 9), array_column($stages, 'index'));
                    $this->assertSame($expected, array_column($stages, 'status'));
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 2 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }
}
