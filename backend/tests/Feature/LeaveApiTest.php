<?php

namespace Tests\Feature;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Http\Resources\LeaveRequestResource;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class LeaveApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Monday. Display timezone is Asia/Kuala_Lumpur.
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

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/leaves')->assertUnauthorized();
        $this->postJson('/api/v1/leaves', [])->assertUnauthorized();
    }

    public function test_staff_applies_and_working_days_exclude_weekends(): void
    {
        $staff = $this->userWithRole('Staff');

        // Friday to Tuesday: Fri, Mon, Tue.
        $this->actingAs($staff)->postJson('/api/v1/leaves', [
            'type' => 'Annual', 'period' => 'Full', 'from' => '2030-03-08', 'to' => '2030-03-12', 'reason' => 'Trip',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'Pending')
            ->assertJsonPath('data.days', 3)
            ->assertJsonPath('data.history.0.action', 'Submitted');
    }

    public function test_half_day_must_be_a_single_day(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->postJson('/api/v1/leaves', [
            'type' => 'Medical', 'period' => 'AM', 'from' => '2030-03-05', 'to' => '2030-03-06',
        ])->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_rejects_overlap_with_own_open_leave_but_allows_am_and_pm(): void
    {
        $staff = $this->userWithRole('Staff');
        LeaveRequest::factory()->create([
            'user_id' => $staff->id, 'period' => 'AM', 'start_date' => '2030-03-05', 'end_date' => '2030-03-05', 'days' => 0.5,
        ]);

        $this->actingAs($staff)->postJson('/api/v1/leaves', [
            'type' => 'Annual', 'period' => 'PM', 'from' => '2030-03-05', 'to' => '2030-03-05',
        ])->assertCreated();

        $this->actingAs($staff)->postJson('/api/v1/leaves', [
            'type' => 'Annual', 'period' => 'Full', 'from' => '2030-03-04', 'to' => '2030-03-06',
        ])->assertUnprocessable()->assertJsonValidationErrors('from');
    }

    public function test_rejects_more_days_than_the_remaining_balance(): void
    {
        $staff = $this->userWithRole('Staff');
        LeaveEntitlement::create(['user_id' => $staff->id, 'year' => 2030, 'type' => 'Replacement', 'days' => 1]);

        $this->actingAs($staff)->postJson('/api/v1/leaves', [
            'type' => 'Replacement', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-06',
        ])->assertUnprocessable()->assertJsonValidationErrors('type');

        // Unpaid leave has no cap.
        $this->actingAs($staff)->postJson('/api/v1/leaves', [
            'type' => 'Unpaid', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-06',
        ])->assertCreated();
    }

    public function test_staff_cannot_apply_for_someone_else(): void
    {
        $staff = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');

        $this->actingAs($staff)->postJson('/api/v1/leaves', [
            'user_id' => $other->id, 'type' => 'Annual', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05',
        ])->assertForbidden();
    }

    public function test_staff_list_only_shows_own_leave(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        LeaveRequest::factory()->create(['user_id' => $staff->id]);
        LeaveRequest::factory()->create();

        $this->actingAs($staff)->getJson('/api/v1/leaves')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($admin)->getJson('/api/v1/leaves')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_list_rejects_an_unknown_period_filter(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->getJson('/api/v1/leaves?period=Evening')
            ->assertUnprocessable()->assertJsonValidationErrors('period');
    }

    public function test_staff_cannot_view_or_edit_another_persons_leave(): void
    {
        $staff = $this->userWithRole('Staff');
        $leave = LeaveRequest::factory()->create();

        $this->actingAs($staff)->getJson("/api/v1/leaves/{$leave->id}")->assertForbidden();
        $this->actingAs($staff)->patchJson("/api/v1/leaves/{$leave->id}", [
            'type' => 'Annual', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05',
        ])->assertForbidden();
    }

    public function test_admin_approves_with_history_and_staff_cannot_approve(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $leave = LeaveRequest::factory()->create(['user_id' => $staff->id]);

        $this->actingAs($staff)->postJson("/api/v1/leaves/{$leave->id}/approve")->assertForbidden();

        $this->actingAs($admin)->postJson("/api/v1/leaves/{$leave->id}/approve", ['note' => 'Enjoy'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Approved')
            ->assertJsonPath('data.decided_by', $admin->name)
            ->assertJsonPath('data.history.0.action', 'Approved')
            ->assertJsonPath('data.history.0.note', 'Enjoy');

        // A decided request cannot be decided again.
        $this->actingAs($admin)->postJson("/api/v1/leaves/{$leave->id}/reject")
            ->assertConflict();
    }

    public function test_approve_response_names_the_staffing_conflict_dates(): void
    {
        config(['leave.staffing_threshold' => 1]);
        $admin = $this->userWithRole('Admin');
        LeaveRequest::factory()->create([
            'status' => LeaveStatus::Approved, 'period' => 'Full', 'start_date' => '2030-03-05', 'end_date' => '2030-03-05', 'days' => 1,
        ]);
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->userWithRole('Staff')->id,
            'status' => LeaveStatus::Pending, 'period' => 'Full', 'start_date' => '2030-03-05', 'end_date' => '2030-03-06', 'days' => 2,
        ]);

        // Spec 5.11: approval still goes ahead, and only the day over the threshold is named.
        $this->actingAs($admin)->postJson("/api/v1/leaves/{$leave->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'Approved')
            ->assertJsonPath('data.staffing_conflicts', ['2030-03-05']);
    }

    public function test_approve_response_has_no_staffing_conflicts_below_the_threshold(): void
    {
        config(['leave.staffing_threshold' => 1]);
        $admin = $this->userWithRole('Admin');
        $leave = LeaveRequest::factory()->create([
            'user_id' => $this->userWithRole('Staff')->id,
            'status' => LeaveStatus::Pending, 'period' => 'Full', 'start_date' => '2030-03-05', 'end_date' => '2030-03-06', 'days' => 2,
        ]);

        $this->actingAs($admin)->postJson("/api/v1/leaves/{$leave->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.staffing_conflicts', []);
    }

    public function test_admin_cannot_decide_own_leave(): void
    {
        $admin = $this->userWithRole('Admin');
        $leave = LeaveRequest::factory()->create(['user_id' => $admin->id]);

        $this->actingAs($admin)->postJson("/api/v1/leaves/{$leave->id}/approve")->assertForbidden();
    }

    public function test_clarification_keeps_request_pending(): void
    {
        $admin = $this->userWithRole('Admin');
        $leave = LeaveRequest::factory()->create();

        $this->actingAs($admin)->postJson("/api/v1/leaves/{$leave->id}/request-clarification", ['note' => 'Who covers you?'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Pending')
            ->assertJsonPath('data.history.0.action', 'Clarification requested');
    }

    public function test_editing_after_a_clarification_request_notifies_managers(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $leave = LeaveRequest::factory()->create(['user_id' => $staff->id, 'type' => 'Unpaid']);
        $edit = ['type' => 'Unpaid', 'period' => 'Full', 'from' => '2030-03-06', 'to' => '2030-03-06'];

        // A plain edit notifies nobody.
        $this->actingAs($staff)->patchJson("/api/v1/leaves/{$leave->id}", $edit)->assertOk();
        $this->assertSame(0, $admin->notifications()->count());

        $this->actingAs($admin)->postJson("/api/v1/leaves/{$leave->id}/request-clarification", ['note' => 'Which day?'])->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/leaves/{$leave->id}", ['from' => '2030-03-07', 'to' => '2030-03-07'] + $edit)->assertOk();

        $notification = $admin->notifications()->sole();
        $this->assertSame('Updated', $notification->data['action']);
        $this->assertSame('leave', $notification->category);
    }

    public function test_only_pending_leave_can_be_edited(): void
    {
        $staff = $this->userWithRole('Staff');
        $leave = LeaveRequest::factory()->approved()->create(['user_id' => $staff->id]);

        $this->actingAs($staff)->patchJson("/api/v1/leaves/{$leave->id}", [
            'type' => 'Annual', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05',
        ])->assertConflict();
    }

    public function test_approved_leave_that_has_ended_cannot_be_cancelled_but_ongoing_leave_can(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $ended = LeaveRequest::factory()->approved()->create([
            'user_id' => $staff->id, 'start_date' => '2030-03-01', 'end_date' => '2030-03-01',
        ]);
        $started = LeaveRequest::factory()->approved()->create([
            'user_id' => $staff->id, 'start_date' => '2030-03-04', 'end_date' => '2030-03-05',
        ]);
        $future = LeaveRequest::factory()->approved()->create([
            'user_id' => $staff->id, 'start_date' => '2030-03-11', 'end_date' => '2030-03-11',
        ]);

        $this->actingAs($staff)->postJson("/api/v1/leaves/{$ended->id}/cancel")->assertStatus(409);
        $this->actingAs($admin)->postJson("/api/v1/leaves/{$ended->id}/cancel")->assertStatus(409);
        $this->actingAs($staff)->postJson("/api/v1/leaves/{$started->id}/cancel")
            ->assertOk()->assertJsonPath('data.status', 'Cancelled');
        $this->actingAs($admin)->postJson("/api/v1/leaves/{$future->id}/cancel")
            ->assertOk()->assertJsonPath('data.status', 'Cancelled');
    }

    public function test_balances_count_approved_as_used_and_pending_separately(): void
    {
        $staff = $this->userWithRole('Staff');
        LeaveRequest::factory()->approved()->create(['user_id' => $staff->id, 'days' => 2]);
        LeaveRequest::factory()->create(['user_id' => $staff->id, 'start_date' => '2030-04-01', 'end_date' => '2030-04-01', 'days' => 1]);
        LeaveRequest::factory()->create(['user_id' => $staff->id, 'status' => LeaveStatus::Rejected, 'days' => 5]);

        $annual = collect($this->actingAs($staff)->getJson('/api/v1/leaves/balances')->assertOk()->json('data'))
            ->firstWhere('type', 'Annual');

        $this->assertEquals(['type' => 'Annual', 'entitled' => 14, 'used' => 2, 'pending' => 1, 'remaining' => 11], $annual);
    }

    public function test_staff_cannot_read_another_persons_balances(): void
    {
        $staff = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');

        $this->actingAs($staff)->getJson("/api/v1/leaves/balances?user_id={$other->id}")->assertForbidden();
    }

    public function test_roster_hides_reasons_and_pending_from_staff(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        LeaveRequest::factory()->approved()->create(['reason' => 'Private medical detail']);
        LeaveRequest::factory()->create();

        $rows = $this->actingAs($staff)->getJson('/api/v1/leaves/roster?date=2030-03-04')->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertArrayNotHasKey('reason', $rows[0]);

        $this->actingAs($admin)->getJson('/api/v1/leaves/roster?date=2030-03-04')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_calendar_lists_approved_leave_on_working_days(): void
    {
        $staff = $this->userWithRole('Staff');
        // Friday to Monday covers a weekend.
        LeaveRequest::factory()->approved()->create(['start_date' => '2030-03-08', 'end_date' => '2030-03-11']);
        LeaveRequest::factory()->create(['start_date' => '2030-03-08', 'end_date' => '2030-03-08']);

        $events = collect($this->actingAs($staff)->getJson('/api/v1/calendar?from=2030-03-01&to=2030-03-31')->json('data'))
            ->where('type', 'leave');

        $this->assertSame(['2030-03-08', '2030-03-11'], $events->pluck('date')->values()->all());
    }

    public function test_medical_leave_reads_away_to_other_staff_in_roster_and_calendar(): void
    {
        $applicant = $this->userWithRole('Staff');
        $colleague = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        LeaveRequest::factory()->approved()->create(['user_id' => $applicant->id, 'type' => LeaveType::Medical]);

        foreach ([[$colleague, 'Away'], [$applicant, 'Medical'], [$admin, 'Medical']] as [$viewer, $expected]) {
            $this->actingAs($viewer)->getJson('/api/v1/leaves/roster?date=2030-03-04')
                ->assertOk()->assertJsonPath('data.0.type', $expected);
            $this->actingAs($viewer)->getJson('/api/v1/leaves/calendar?from=2030-03-01&to=2030-03-31')
                ->assertOk()->assertJsonPath('data.0.type', $expected);
        }
    }

    public function test_resource_omits_restricted_fields_unless_viewer_can_see_details(): void
    {
        $applicant = $this->userWithRole('Staff');
        $colleague = $this->userWithRole('Staff');
        $leave = LeaveRequest::factory()->create([
            'user_id' => $applicant->id, 'notes' => 'Private', 'attachment_name' => 'mc.pdf', 'attachment_path' => 'leave-attachments/1/x.pdf',
        ]);

        $resolve = fn (User $viewer) => (new LeaveRequestResource($leave))
            ->resolve(Request::create('/')->setUserResolver(fn () => $viewer));

        $hidden = $resolve($colleague);
        foreach (['reason', 'notes', 'attachment_name', 'attachment_path'] as $key) {
            $this->assertArrayNotHasKey($key, $hidden);
        }

        $shown = $resolve($applicant);
        $this->assertSame('Private', $shown['notes']);
        $this->assertSame('mc.pdf', $shown['attachment_name']);
        $this->assertArrayHasKey('reason', $shown);
        $this->assertArrayNotHasKey('attachment_path', $shown);
    }
}
