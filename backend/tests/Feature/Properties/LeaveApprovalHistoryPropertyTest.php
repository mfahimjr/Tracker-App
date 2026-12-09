<?php

namespace Tests\Feature\Properties;

use App\Enums\LeaveAction;
use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveApprovalHistoryPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-leave, Property 10: Approval_History is append-only and traces every transition
     *
     * For a random sequence of submit, zero or more edits, then zero or one of approve, reject or
     * cancel, the history starts with Submitted, holds one entry per performed operation, is never
     * empty, ends with the action matching the final status when the request is decided, and
     * earlier entries are never altered by later operations.
     *
     * Validates: Requirements 2.5, 3.2, 4.4, 5.4, 6.1, 6.2
     */
    public function test_approval_history_is_append_only_and_traces_every_transition(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        // Spec 12.6 allows 30 writes a minute; the property needs more than that.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seed(RoleSeeder::class);
        $manager = $this->userWithRole('Admin');
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $applicant = $this->userWithRole('Staff');
                $expected = [];
                $snapshots = [];

                $start = $this->weekday($rng);
                $id = $this->actingAs($applicant)->postJson('/api/v1/leaves', $this->payload($rng, $start))
                    ->assertCreated()->json('data.id');
                $expected[] = LeaveAction::Submitted;
                $this->assertHistory($id, $expected, $snapshots);

                $edits = $rng->getInt(0, 3);
                for ($e = 0; $e < $edits; $e++) {
                    $this->actingAs($applicant)->patchJson("/api/v1/leaves/{$id}", $this->payload($rng, $this->weekday($rng)))
                        ->assertOk();
                    $expected[] = LeaveAction::Updated;
                    $this->assertHistory($id, $expected, $snapshots);
                }

                $final = $rng->getInt(0, 3);
                if ($final === 1) {
                    $this->actingAs($manager)->postJson("/api/v1/leaves/{$id}/approve", ['note' => 'Ok'])->assertOk();
                    $expected[] = LeaveAction::Approved;
                } elseif ($final === 2) {
                    $this->actingAs($manager)->postJson("/api/v1/leaves/{$id}/reject", ['note' => 'Not possible'])->assertOk();
                    $expected[] = LeaveAction::Rejected;
                } elseif ($final === 3) {
                    $this->actingAs($applicant)->postJson("/api/v1/leaves/{$id}/cancel", ['note' => 'Plans changed'])->assertOk();
                    $expected[] = LeaveAction::Cancelled;
                }
                $this->assertHistory($id, $expected, $snapshots);

                $leave = LeaveRequest::findOrFail($id);
                $last = end($expected);
                $statusFor = [
                    LeaveAction::Approved->value => LeaveStatus::Approved,
                    LeaveAction::Rejected->value => LeaveStatus::Rejected,
                    LeaveAction::Cancelled->value => LeaveStatus::Cancelled,
                ];
                if (isset($statusFor[$last->value])) {
                    $this->assertSame($statusFor[$last->value], $leave->status, 'last entry matches final status');
                } else {
                    $this->assertSame(LeaveStatus::Pending, $leave->status, 'undecided request stays Pending');
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 10 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * Asserts the history equals the expected action list and that entries seen earlier are unchanged.
     *
     * @param  array<int, LeaveAction>  $expected
     * @param  array<int, array<string, mixed>>  $snapshots
     */
    private function assertHistory(int $id, array $expected, array &$snapshots): void
    {
        $history = LeaveRequest::findOrFail($id)->history()->orderBy('id')->get();

        $this->assertNotEmpty($history, 'history never empty');
        $this->assertSame($expected, $history->map(fn ($entry) => $entry->action)->all(), 'one entry per operation, in order');
        $this->assertSame(LeaveAction::Submitted, $history->first()->action, 'Submitted first');

        foreach ($history as $index => $entry) {
            $current = $entry->only(['id', 'actor_id', 'action', 'note', 'created_at']);
            if (isset($snapshots[$index])) {
                $this->assertEquals($snapshots[$index], $current, "entry $index unchanged");
            }
            $snapshots[$index] = $current;
        }
    }

    /** @return array<string, string> */
    private function payload(Randomizer $rng, CarbonImmutable $start): array
    {
        $periods = LeavePeriod::cases();
        $period = $periods[$rng->getInt(0, count($periods) - 1)];
        $end = $period === LeavePeriod::Full ? $start->addDays($rng->getInt(0, 3)) : $start;

        return [
            'type' => LeaveType::Annual->value,
            'period' => $period->value,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'reason' => 'Reason '.$rng->getInt(1, 1000),
        ];
    }

    private function weekday(Randomizer $rng): CarbonImmutable
    {
        $start = CarbonImmutable::parse('2030-03-01')->addDays($rng->getInt(0, 200));
        while ($start->isWeekend()) {
            $start = $start->addDay();
        }

        return $start;
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
