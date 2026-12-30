<?php

namespace Tests\Feature\Properties;

use App\Enums\LeaveAction;
use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\LeaveDays;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveEditStateMachinePropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-leave, Property 7: Edit obeys the Pending-only state machine and recalculates days
     *
     * For a random leave request in a random status and a random actor, PATCH succeeds, recalculates
     * days and appends one Updated history entry if and only if the request is Pending and the actor
     * is the Applicant. Pending edited by someone else is 403, non-Pending edited by the Applicant
     * is 409, and every refused edit leaves the request and its history untouched. Edits may overlap
     * the request's own dates and use balance the request itself already holds.
     *
     * Validates: Requirements 3.1, 3.2, 3.3, 3.4, 3.5
     */
    public function test_edit_obeys_pending_only_state_machine_and_recalculates_days(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        // Spec 12.6 allows 30 writes a minute; the property needs more than that.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seed(RoleSeeder::class);
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('Admin');
        $otherStaff = User::factory()->create(['is_active' => true]);
        $otherStaff->assignRole('Staff');
        $statuses = LeaveStatus::cases();
        $periods = LeavePeriod::cases();
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $applicant = User::factory()->create(['is_active' => true]);
                $applicant->assignRole('Staff');

                [$from, $to, $period] = $this->randomDates($rng, $periods);
                $status = $statuses[$rng->getInt(0, count($statuses) - 1)];
                $leave = LeaveRequest::factory()->create([
                    'user_id' => $applicant->id,
                    'type' => LeaveType::Annual,
                    'period' => $period,
                    'start_date' => $from,
                    'end_date' => $to,
                    'days' => LeaveDays::count($from, $to, $period),
                    'status' => $status,
                ]);
                $leave->history()->create(['actor_id' => $applicant->id, 'action' => LeaveAction::Submitted]);

                $actorKind = $rng->getInt(0, 2);
                $actor = [$applicant, $otherStaff, $manager][$actorKind];
                $isApplicant = $actorKind === 0;
                $pending = $status === LeaveStatus::Pending;

                [$newFrom, $newTo, $newPeriod] = $this->randomDates($rng, $periods);
                $payload = [
                    'type' => LeaveType::Annual->value,
                    'period' => $newPeriod->value,
                    'from' => $newFrom,
                    'to' => $newTo,
                    'reason' => 'Edited '.$rng->getInt(1, 1_000_000),
                ];

                $before = LeaveRequest::query()->find($leave->id)->getAttributes();
                $historyBefore = $leave->history()->count();

                $response = $this->actingAs($actor)->patchJson("/api/v1/leaves/{$leave->id}", $payload);

                $after = LeaveRequest::query()->find($leave->id);
                $historyAfter = $leave->history()->get();

                if ($pending && $isApplicant) {
                    $response->assertOk();
                    $this->assertSame(CarbonImmutable::parse($newFrom)->toDateString(), $after->start_date->toDateString(), 'start_date');
                    $this->assertSame(CarbonImmutable::parse($newTo)->toDateString(), $after->end_date->toDateString(), 'end_date');
                    $this->assertSame($newPeriod, $after->period, 'period');
                    $this->assertSame(LeaveDays::count($newFrom, $newTo, $newPeriod), (float) $after->days, 'days recalculated');
                    $this->assertSame(LeaveStatus::Pending, $after->status, 'status stays Pending');
                    $this->assertCount($historyBefore + 1, $historyAfter, 'one history entry added');
                    $last = $historyAfter->last();
                    $this->assertSame(LeaveAction::Updated, $last->action, 'last history action');
                    $this->assertSame($applicant->id, (int) $last->actor_id, 'history actor');

                    continue;
                }

                if ($pending) {
                    $response->assertForbidden();
                } elseif ($isApplicant) {
                    $response->assertStatus(409);
                } else {
                    $this->assertContains($response->getStatusCode(), [403, 409], 'non-applicant on non-Pending is refused');
                }
                $this->assertSame($before, $after->getAttributes(), 'refused edit leaves the request unchanged');
                $this->assertCount($historyBefore, $historyAfter, 'refused edit adds no history');
            }
        } catch (Throwable $e) {
            $this->fail("Property 7 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * Annual allows 14 days, and a Full range can use up to 14 working days, so an edit that fits
     * only when the request is excluded from its own balance and overlap checks is generated often.
     *
     * @param  array<int, LeavePeriod>  $periods
     * @return array{0: string, 1: string, 2: LeavePeriod}
     */
    private function randomDates(Randomizer $rng, array $periods): array
    {
        $start = CarbonImmutable::parse('2030-03-01')->addDays($rng->getInt(0, 20));
        while ($start->isWeekend()) {
            $start = $start->addDay();
        }
        $period = $periods[$rng->getInt(0, count($periods) - 1)];
        // An 18-day span holds at most 14 working days; 19 days can hold 15 and exceed the balance.
        $end = $period === LeavePeriod::Full ? $start->addDays($rng->getInt(0, 17)) : $start;

        return [$start->toDateString(), $end->toDateString(), $period];
    }
}
