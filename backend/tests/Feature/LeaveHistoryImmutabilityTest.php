<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// Spec 6.1, 6.2, 6.4: leave requests are never deleted and their approval history is append-only.
class LeaveHistoryImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2030-03-04 02:00:00');
        CarbonImmutable::setTestNow('2030-03-04 02:00:00');
        $this->seed(RoleSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_no_delete_route_exists_for_leaves_or_their_history(): void
    {
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1/leaves')) {
                continue;
            }

            $this->assertNotContains('DELETE', $route->methods(), "DELETE route found: {$uri}");

            if (str_contains($uri, 'history') || str_contains($uri, 'approval')) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), "History route is not read-only: {$uri}");
            }
        }
    }

    public function test_delete_request_to_a_leave_is_not_allowed(): void
    {
        $staff = $this->userWithRole('Staff');
        $id = $this->actingAs($staff)->postJson('/api/v1/leaves', [
            'type' => 'Annual', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05',
        ])->assertCreated()->json('data.id');

        $this->deleteJson("/api/v1/leaves/{$id}")->assertStatus(405);
    }

    public function test_show_returns_history_in_chronological_order(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');

        $id = $this->actingAs($staff)->postJson('/api/v1/leaves', [
            'type' => 'Annual', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05',
        ])->assertCreated()->json('data.id');

        Carbon::setTestNow('2030-03-04 03:00:00');
        $this->actingAs($staff)->putJson("/api/v1/leaves/{$id}", [
            'type' => 'Annual', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-06',
        ])->assertOk();

        Carbon::setTestNow('2030-03-04 04:00:00');
        $this->actingAs($admin)->postJson("/api/v1/leaves/{$id}/request-clarification", ['note' => 'Why?'])->assertOk();

        Carbon::setTestNow('2030-03-04 05:00:00');
        $this->actingAs($admin)->postJson("/api/v1/leaves/{$id}/approve")->assertOk();

        $history = $this->actingAs($staff)->getJson("/api/v1/leaves/{$id}")->assertOk()->json('data.history');

        $this->assertSame(
            ['Submitted', 'Updated', 'Clarification requested', 'Approved'],
            array_column($history, 'action')
        );
        $times = array_column($history, 'at');
        $sorted = $times;
        sort($sorted);
        $this->assertSame($sorted, $times);
    }
}
