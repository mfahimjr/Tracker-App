<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveCalendarAvailabilityApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_requires_authentication(): void
    {
        $query = '?from=2030-03-01&to=2030-03-31';

        $this->getJson('/api/v1/leaves/calendar'.$query)->assertUnauthorized();
        $this->getJson('/api/v1/leaves/availability'.$query)->assertUnauthorized();
    }

    public function test_staff_gets_calendar_with_approved_leave_only(): void
    {
        $staff = $this->userWithRole('Staff');
        LeaveRequest::factory()->create([
            'status' => 'Approved', 'start_date' => '2030-03-05', 'end_date' => '2030-03-06',
        ]);
        LeaveRequest::factory()->create([
            'status' => 'Pending', 'start_date' => '2030-03-07', 'end_date' => '2030-03-07',
        ]);

        $this->actingAs($staff)->getJson('/api/v1/leaves/calendar?from=2030-03-01&to=2030-03-31')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'Approved')
            ->assertJsonPath('data.0.pending', false);
    }

    public function test_admin_gets_availability(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)->getJson('/api/v1/leaves/availability?from=2030-03-01&to=2030-03-31')
            ->assertOk()
            ->assertJsonStructure(['data' => ['threshold', 'days', 'overlap_groups']]);
    }

    public function test_staff_cannot_view_availability(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->getJson('/api/v1/leaves/availability?from=2030-03-01&to=2030-03-31')
            ->assertForbidden();
    }

    public function test_range_over_93_days_is_rejected(): void
    {
        $admin = $this->userWithRole('Admin');

        // 2030-01-01 to 2030-04-04 is 94 days inclusive.
        foreach (['calendar', 'availability'] as $path) {
            $this->actingAs($admin)->getJson("/api/v1/leaves/{$path}?from=2030-01-01&to=2030-04-04")
                ->assertUnprocessable()->assertJsonValidationErrors('to');
        }

        // 93 days inclusive is accepted.
        $this->actingAs($admin)->getJson('/api/v1/leaves/calendar?from=2030-01-01&to=2030-04-03')->assertOk();
    }

    public function test_inverted_or_missing_range_is_rejected(): void
    {
        $admin = $this->userWithRole('Admin');

        foreach (['calendar', 'availability'] as $path) {
            $this->actingAs($admin)->getJson("/api/v1/leaves/{$path}?from=2030-03-10&to=2030-03-01")
                ->assertUnprocessable()->assertJsonValidationErrors('to');
            $this->actingAs($admin)->getJson("/api/v1/leaves/{$path}")
                ->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
        }
    }
}
