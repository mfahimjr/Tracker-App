<?php

namespace Tests\Feature\Properties;

use App\Enums\LeaveAction;
use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveCancelPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /** Monday 2030-03-04 in the display timezone (Asia/Kuala_Lumpur). */
    private const NOW = '2030-03-04 02:00:00';

    private const TODAY = '2030-03-04';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::NOW);
        CarbonImmutable::setTestNow(self::NOW);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /**
     * Feature: tracker-2-leave, Property 8: Cancellation follows the status/date/role matrix and restores the Balance
     *
     * For random status, end date (past, today, future) and actor (applicant, other Staff, Admin,
     * CEO), cancel returns 403 for other Staff, 409 for Rejected, Cancelled or ended Approved
     * leave, and 200 otherwise. On success the days leave the Balance and one Cancelled history
     * entry is appended. On failure the status, Balance and history are unchanged.
     *
     * Validates: Requirements 4.1, 4.2, 4.3, 4.4, 4.5, 4.6, 4.7
     */
    public function test_cancellation_follows_status_date_role_matrix_and_restores_balance(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        // Spec 12.6 allows 30 writes a minute; the property needs more than that.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seed(RoleSeeder::class);
        $applicant = $this->userWithRole('Staff');
        $actors = [
            'applicant' => $applicant,
            'other' => $this->userWithRole('Staff'),
            'Admin' => $this->userWithRole('Admin'),
            'CEO' => $this->userWithRole('CEO'),
        ];
        $actorKeys = array_keys($actors);
        $statuses = LeaveStatus::cases();
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $status = $statuses[$rng->getInt(0, count($statuses) - 1)];
                $offset = $rng->getInt(-10, 10);
                $end = CarbonImmutable::parse(self::TODAY)->addDays($offset);
                $start = $end->subDays($rng->getInt(0, 3));
                $days = $rng->getInt(1, 2);
                $actorKey = $actorKeys[$rng->getInt(0, count($actorKeys) - 1)];
                $actor = $actors[$actorKey];

                $leave = LeaveRequest::factory()->create([
                    'user_id' => $applicant->id,
                    'status' => $status,
                    'start_date' => $start->toDateString(),
                    'end_date' => $end->toDateString(),
                    'days' => $days,
                ]);

                $balanceBefore = $this->heldDays($applicant, $actors['Admin']);
                $historyBefore = $leave->history()->count();

                $expected = match (true) {
                    $actorKey === 'other' => 403,
                    in_array($status, [LeaveStatus::Rejected, LeaveStatus::Cancelled], true) => 409,
                    $status === LeaveStatus::Approved && $offset < 0 => 409,
                    default => 200,
                };

                $response = $this->actingAs($actor)->postJson("/api/v1/leaves/{$leave->id}/cancel", ['note' => 'Plans changed']);
                $response->assertStatus($expected);

                $leave->refresh();
                $balanceAfter = $this->heldDays($applicant, $actors['Admin']);

                if ($expected === 200) {
                    $this->assertSame(LeaveStatus::Cancelled, $leave->status, 'status');
                    $this->assertEqualsWithDelta($balanceBefore - $days, $balanceAfter, 0.001, 'balance restored');
                    $this->assertSame($historyBefore + 1, $leave->history()->count(), 'history appended');
                    $entry = $leave->history()->latest('id')->first();
                    $this->assertSame(LeaveAction::Cancelled, $entry->action);
                    $this->assertSame($actor->id, $entry->actor_id);
                    $this->assertSame('Plans changed', $entry->note);
                } else {
                    $this->assertSame($status, $leave->status, 'status unchanged');
                    $this->assertEqualsWithDelta($balanceBefore, $balanceAfter, 0.001, 'balance unchanged');
                    $this->assertSame($historyBefore, $leave->history()->count(), 'history unchanged');
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 8 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /** Pending plus used Annual days for 2030, read through the balances endpoint. */
    private function heldDays(User $employee, User $viewer): float
    {
        $rows = $this->actingAs($viewer)->getJson("/api/v1/leaves/balances?user_id={$employee->id}&year=2030")
            ->assertOk()->json('data');
        $annual = collect($rows)->firstWhere('type', 'Annual');

        return (float) $annual['used'] + (float) $annual['pending'];
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
