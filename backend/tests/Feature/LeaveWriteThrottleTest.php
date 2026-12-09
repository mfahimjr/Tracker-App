<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 12.6: Leave_API writes allow 30 requests a minute per user.
 */
class LeaveWriteThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function staff(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('Staff');

        return $user;
    }

    public function test_the_31st_leave_write_in_a_minute_is_throttled(): void
    {
        $applicant = $this->staff();
        $leave = LeaveRequest::factory()->create(['user_id' => $applicant->id]);

        // Invalid payloads still count as hits, so no Leave rows are needed.
        for ($i = 0; $i < 29; $i++) {
            $this->actingAs($applicant)->postJson('/api/v1/leaves', [])->assertUnprocessable();
        }
        $this->actingAs($applicant)->putJson('/api/v1/leave-entitlements', [])->assertUnprocessable();

        // Multipart updates use POST with _method=PUT and must hit the same bucket.
        $this->actingAs($applicant)
            ->post("/api/v1/leaves/{$leave->id}", ['_method' => 'PUT'], ['Accept' => 'application/json'])
            ->assertTooManyRequests();
    }

    public function test_the_limit_is_per_user(): void
    {
        $first = $this->staff();
        $second = $this->staff();

        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($first)->postJson('/api/v1/leaves', [])->assertUnprocessable();
        }
        $this->actingAs($first)->postJson('/api/v1/leaves', [])->assertTooManyRequests();

        $this->actingAs($second)->postJson('/api/v1/leaves', [])->assertUnprocessable();
    }
}
