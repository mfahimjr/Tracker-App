<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Spec 7.7: the leave list must not issue more queries as the number of rows grows. */
class LeaveIndexQueryCountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function seedLeaves(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            LeaveRequest::factory()->approved()->create([
                'relief_user_id' => User::factory()->create()->id,
                'decided_by' => User::factory()->create()->id,
            ]);
        }
    }

    private function queriesForIndex(User $user): int
    {
        // Warm up so one-off queries (permission cache, session) do not skew the count.
        $this->actingAs($user)->getJson('/api/v1/leaves?per_page=100')->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->actingAs($user)->getJson('/api/v1/leaves?per_page=100')->assertOk();
        DB::disableQueryLog();

        $this->assertNotEmpty($response->json('data'));

        return count(DB::getQueryLog());
    }

    public function test_manager_list_query_count_is_constant_regardless_of_rows(): void
    {
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('Admin');

        $this->seedLeaves(2);
        $few = $this->queriesForIndex($manager);

        $this->seedLeaves(18);
        $many = $this->queriesForIndex($manager);

        $this->assertSame($few, $many, "Query count grew from {$few} to {$many}: N+1 in leave list.");
    }

    public function test_staff_list_query_count_is_constant_regardless_of_rows(): void
    {
        $staff = User::factory()->create(['is_active' => true]);
        $staff->assignRole('Staff');

        $this->seedOwnLeaves($staff, 2);
        $few = $this->queriesForIndex($staff);

        $this->seedOwnLeaves($staff, 18);
        $many = $this->queriesForIndex($staff);

        $this->assertSame($few, $many, "Query count grew from {$few} to {$many}: N+1 in leave list.");
    }

    private function seedOwnLeaves(User $owner, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            LeaveRequest::factory()->approved()->create([
                'user_id' => $owner->id,
                'relief_user_id' => User::factory()->create()->id,
                'decided_by' => User::factory()->create()->id,
            ]);
        }
    }
}
