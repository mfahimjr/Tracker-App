<?php

namespace Tests\Feature\Properties;

use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class ProjectVisibilityPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-foundation, Property 4: Project visibility
     *
     * CEO and Admin see every project. Staff see exactly the projects they own or are a
     * member of. Any other project id cannot be fetched (403 or 404).
     *
     * Validates: Requirements 7.1, 9.3, 9.4
     */
    public function test_project_visibility_by_role_and_membership(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);

        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                Project::query()->delete();
                User::query()->delete();

                $users = [];
                foreach (['CEO', 'Admin'] as $role) {
                    $user = User::factory()->create(['is_active' => true]);
                    $user->assignRole($role);
                    $users[$role] = $user;
                }

                $staff = [];
                $staffCount = $rng->getInt(1, 4);
                for ($s = 0; $s < $staffCount; $s++) {
                    $user = User::factory()->create(['is_active' => true]);
                    $user->assignRole('Staff');
                    $staff[] = $user;
                }

                $everyone = [...array_values($users), ...$staff];
                $projectIds = [];
                $expected = array_map(fn () => [], $staff);

                $projectCount = $rng->getInt(0, 8);
                for ($p = 0; $p < $projectCount; $p++) {
                    $owner = $everyone[$rng->getInt(0, count($everyone) - 1)];
                    $project = Project::factory()->create(['owner_id' => $owner->id]);
                    $projectIds[] = $project->id;

                    $memberIds = [];
                    foreach ($everyone as $candidate) {
                        if ($rng->getInt(0, 2) === 0) {
                            $memberIds[] = $candidate->id;
                        }
                    }
                    $project->members()->sync($memberIds);

                    foreach ($staff as $k => $member) {
                        if ($owner->id === $member->id || in_array($member->id, $memberIds, true)) {
                            $expected[$k][] = $project->id;
                        }
                    }
                }

                sort($projectIds);

                foreach ($users as $viewer) {
                    $listed = $this->actingAs($viewer)->getJson('/api/v1/projects?per_page=100')
                        ->assertOk()->json('data');
                    $ids = array_column($listed, 'id');
                    sort($ids);
                    $this->assertSame($projectIds, $ids, 'CEO/Admin see all projects');
                }

                foreach ($staff as $k => $viewer) {
                    $visible = $expected[$k];
                    sort($visible);

                    $listed = $this->actingAs($viewer)->getJson('/api/v1/projects?per_page=100')
                        ->assertOk()->json('data');
                    $ids = array_column($listed, 'id');
                    sort($ids);
                    $this->assertSame($visible, $ids, 'Staff see exactly owned or member projects');

                    foreach (array_diff($projectIds, $visible) as $hiddenId) {
                        $status = $this->actingAs($viewer)->getJson("/api/v1/projects/$hiddenId")->getStatusCode();
                        $this->assertContains($status, [403, 404], "project $hiddenId must not be fetchable");
                    }
                    foreach ($visible as $visibleId) {
                        $this->actingAs($viewer)->getJson("/api/v1/projects/$visibleId")->assertOk();
                    }
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 4 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }
}
