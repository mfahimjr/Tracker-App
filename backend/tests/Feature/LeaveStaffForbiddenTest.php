<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Staff cannot read another user's Leave_Request, balances, availability or Overlap data
 * (spec 8.3, 9.8, 12.3, 12.4, 16.1).
 */
class LeaveStaffForbiddenTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2030-03-01 02:00:00');
        CarbonImmutable::setTestNow('2030-03-01 02:00:00');
        $this->seed(RoleSeeder::class);

        $this->staff = $this->userWithRole('Staff');
        $this->colleague = $this->userWithRole('Staff');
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

    public function test_staff_cannot_view_another_users_leave_request(): void
    {
        $pending = LeaveRequest::factory()->for($this->colleague)->create();
        $approved = LeaveRequest::factory()->for($this->colleague)->approved()->create([
            'start_date' => '2030-03-11', 'end_date' => '2030-03-11', 'days' => 1,
        ]);

        foreach ([$pending, $approved] as $leave) {
            $this->actingAs($this->staff)->getJson("/api/v1/leaves/{$leave->id}")
                ->assertForbidden()
                ->assertJsonMissingPath('data');
        }
    }

    public function test_staff_listing_with_another_user_id_returns_none_of_their_requests(): void
    {
        LeaveRequest::factory()->for($this->colleague)->create();

        $this->actingAs($this->staff)->getJson("/api/v1/leaves?user_id={$this->colleague->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_staff_cannot_download_another_users_attachment(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('leave-attachments/1/mc.pdf', '%PDF-1.4');
        $leave = LeaveRequest::factory()->for($this->colleague)->create([
            'type' => 'Medical', 'attachment_path' => 'leave-attachments/1/mc.pdf', 'attachment_name' => 'mc-sample.pdf',
        ]);

        $this->actingAs($this->staff)->get("/api/v1/leaves/{$leave->id}/attachment", ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_staff_cannot_view_another_users_balances(): void
    {
        $this->actingAs($this->staff)->getJson("/api/v1/leaves/balances?user_id={$this->colleague->id}")
            ->assertForbidden()
            ->assertJsonMissingPath('data');

        // Their own balances stay available, with or without the explicit user_id.
        $this->actingAs($this->staff)->getJson("/api/v1/leaves/balances?user_id={$this->staff->id}")->assertOk();
        $this->actingAs($this->staff)->getJson('/api/v1/leaves/balances')->assertOk();
    }

    public function test_staff_cannot_view_availability_or_overlap_groups(): void
    {
        LeaveRequest::factory()->for($this->colleague)->create();
        LeaveRequest::factory()->for($this->userWithRole('Staff'))->create();

        $this->actingAs($this->staff)->getJson('/api/v1/leaves/availability?from=2030-03-01&to=2030-03-31')
            ->assertForbidden()
            ->assertJsonMissingPath('data.overlap_groups');
    }

    public function test_staff_get_403_from_availability_even_with_an_invalid_range(): void
    {
        // Spec 9.8: the role check runs before validation, so Staff never get a 422 here.
        $this->actingAs($this->staff)->getJson('/api/v1/leaves/availability')->assertForbidden();
        $this->actingAs($this->staff)->getJson('/api/v1/leaves/availability?from=2030-03-31&to=2030-03-01')
            ->assertForbidden();
    }

    public function test_staff_viewing_own_pending_request_gets_no_overlap_data(): void
    {
        $own = LeaveRequest::factory()->for($this->staff)->create();
        // Another applicant's holding request overlaps the same days.
        LeaveRequest::factory()->for($this->colleague)->approved()->create();

        $this->actingAs($this->staff)->getJson("/api/v1/leaves/{$own->id}")
            ->assertOk()
            ->assertJsonPath('data.overlaps', [])
            ->assertJsonPath('data.staffing_conflicts', [])
            ->assertJsonPath('data.relief_conflict', false);
    }

    public function test_staff_cannot_list_or_change_entitlements(): void
    {
        $this->actingAs($this->staff)->getJson('/api/v1/leave-entitlements')
            ->assertForbidden()
            ->assertJsonMissingPath('data');

        $this->actingAs($this->staff)->putJson('/api/v1/leave-entitlements', [
            'user_id' => $this->colleague->id, 'year' => 2030, 'type' => 'Annual', 'days' => 30,
        ])->assertForbidden();
    }
}
