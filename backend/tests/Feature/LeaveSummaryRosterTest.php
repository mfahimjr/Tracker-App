<?php

namespace Tests\Feature;

use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Spec 10.1-10.5, 16.1: GET /api/v1/leaves/summary and GET /api/v1/leaves/roster.
class LeaveSummaryRosterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Monday 10:00 in the display timezone (Asia/Kuala_Lumpur), so "today" is 2030-03-04.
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

    private function approvedOn(string $from, string $to, array $attributes = []): LeaveRequest
    {
        return LeaveRequest::factory()->approved()->create(['start_date' => $from, 'end_date' => $to] + $attributes);
    }

    public function test_staff_summary_returns_roster_upcoming_and_own_balances_without_pending(): void
    {
        $staff = $this->userWithRole('Staff');
        $relief = $this->userWithRole('Staff');

        $today = $this->approvedOn('2030-03-04', '2030-03-04', ['period' => LeavePeriod::PM, 'days' => 0.5, 'relief_user_id' => $relief->id]);
        LeaveRequest::factory()->create(['start_date' => '2030-03-04', 'end_date' => '2030-03-04']);

        $soon = $this->approvedOn('2030-03-05', '2030-03-05');
        $lastDay = $this->approvedOn('2030-03-18', '2030-03-18');
        $this->approvedOn('2030-03-19', '2030-03-19');
        LeaveRequest::factory()->create(['start_date' => '2030-03-06', 'end_date' => '2030-03-06']);

        // Staff's own leave, outside the 14-day window so it only affects balances.
        $this->approvedOn('2030-05-06', '2030-05-07', ['user_id' => $staff->id, 'days' => 2]);
        LeaveRequest::factory()->create(['user_id' => $staff->id, 'start_date' => '2030-06-03', 'end_date' => '2030-06-03', 'days' => 1]);

        $data = $this->actingAs($staff)->getJson('/api/v1/leaves/summary')->assertOk()->json('data');

        $this->assertSame('2030-03-04', $data['date']);
        $this->assertSame([$today->id], array_column($data['roster'], 'id'));
        $this->assertSame('PM', $data['roster'][0]['period']);
        $this->assertSame($relief->name, $data['roster'][0]['relief']);
        $this->assertSame([$soon->id, $lastDay->id], array_column($data['upcoming'], 'id'));

        $this->assertSame(2030, $data['balances']['year']);
        $annual = collect($data['balances']['items'])->firstWhere('type', 'Annual');
        $this->assertEquals(['type' => 'Annual', 'entitled' => 14, 'used' => 2, 'pending' => 1, 'remaining' => 11], $annual);

        $this->assertArrayNotHasKey('pending', $data);
    }

    public function test_manager_summary_includes_pending_count_and_five_oldest_first(): void
    {
        $admin = $this->userWithRole('Admin');

        // Created in reverse of submission time so ordering must come from created_at, not id.
        $pending = collect(range(6, 1))->map(fn (int $daysAgo) => LeaveRequest::factory()->create([
            'start_date' => '2030-04-01', 'end_date' => '2030-04-01', 'days' => 1,
            'created_at' => CarbonImmutable::now()->subDays($daysAgo),
        ]));
        $this->approvedOn('2030-04-02', '2030-04-02');
        LeaveRequest::factory()->create(['status' => LeaveStatus::Rejected]);

        $data = $this->actingAs($admin)->getJson('/api/v1/leaves/summary')->assertOk()->json('data');

        $this->assertSame(6, $data['pending']['count']);
        $this->assertSame(
            $pending->take(5)->pluck('id')->all(),
            array_column($data['pending']['oldest'], 'id'),
        );
        $this->assertSame('Pending', $data['pending']['oldest'][0]['status']);
        $this->assertEquals(1, $data['pending']['oldest'][0]['days']);
        $this->assertArrayHasKey('submitted_at', $data['pending']['oldest'][0]);
        $this->assertArrayNotHasKey('reason', $data['pending']['oldest'][0]);

        // The count follows the database.
        $pending->first()->update(['status' => LeaveStatus::Approved]);
        $this->actingAs($admin)->getJson('/api/v1/leaves/summary')->assertJsonPath('data.pending.count', 5);
    }

    public function test_roster_returns_approved_leave_on_the_date_with_period_and_relief(): void
    {
        $staff = $this->userWithRole('Staff');
        $relief = $this->userWithRole('Staff');

        $halfDay = $this->approvedOn('2030-03-06', '2030-03-06', ['period' => LeavePeriod::AM, 'days' => 0.5, 'relief_user_id' => $relief->id]);
        $spanning = $this->approvedOn('2030-03-05', '2030-03-07', ['days' => 3]);
        LeaveRequest::factory()->create(['start_date' => '2030-03-06', 'end_date' => '2030-03-06']);
        $this->approvedOn('2030-03-07', '2030-03-07');

        $rows = collect($this->actingAs($staff)->getJson('/api/v1/leaves/roster?date=2030-03-06')->assertOk()->json('data'));

        $this->assertEqualsCanonicalizing([$halfDay->id, $spanning->id], $rows->pluck('id')->all());
        $row = $rows->firstWhere('id', $halfDay->id);
        $this->assertSame('AM', $row['period']);
        $this->assertSame($relief->name, $row['relief']);
        $this->assertSame($halfDay->user->name, $row['employee']['name']);
        $this->assertSame('Approved', $row['status']);
        $this->assertNull($rows->firstWhere('id', $spanning->id)['relief']);
    }

    public function test_roster_rejects_a_missing_or_invalid_date(): void
    {
        $staff = $this->userWithRole('Staff');

        foreach (['', '?date=', '?date=2030-02-30', '?date=03/04/2030'] as $query) {
            $this->actingAs($staff)->getJson('/api/v1/leaves/roster'.$query)
                ->assertUnprocessable()->assertJsonValidationErrors('date');
        }
    }

    public function test_summary_and_roster_require_authentication(): void
    {
        $this->getJson('/api/v1/leaves/summary')->assertUnauthorized();
        $this->getJson('/api/v1/leaves/roster?date=2030-03-04')->assertUnauthorized();
    }
}
