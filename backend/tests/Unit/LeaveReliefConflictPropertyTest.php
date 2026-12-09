<?php

namespace Tests\Unit;

use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Support\LeaveConflicts;
use Carbon\CarbonImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/**
 * Feature: tracker-2-leave, Property 15: Relief-person conflict detection matches its definition.
 *
 * Validates: Requirements 9.7
 *
 * A conflict exists iff the target's relief person has an Approved request sharing at least one
 * working day with the target. Weekends are not working days (see LeaveConflicts docblock), so a
 * request touching the target only on a Saturday or Sunday is not a conflict.
 */
class LeaveReliefConflictPropertyTest extends TestCase
{
    private const ITERATIONS = 200;

    private function leave(int $id, int $user, CarbonImmutable $start, CarbonImmutable $end, LeaveStatus $status, ?int $relief = null): LeaveRequest
    {
        $leave = new LeaveRequest;
        $leave->forceFill([
            'id' => $id, 'user_id' => $user,
            'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
            'status' => $status, 'relief_user_id' => $relief,
        ]);

        return $leave;
    }

    public function test_relief_conflict_iff_relief_person_has_approved_request_sharing_a_working_day(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));
        $base = CarbonImmutable::parse('2025-03-03');
        $statuses = [LeaveStatus::Approved, LeaveStatus::Approved, LeaveStatus::Pending];

        for ($i = 0; $i < self::ITERATIONS; $i++) {
            $context = "seed={$seed} iteration={$i}";

            $start = $base->addDays($rng->getInt(0, 20));
            $target = $this->leave(1, 1, $start, $start->addDays($rng->getInt(0, 9)), LeaveStatus::Pending,
                $rng->getInt(0, 4) === 0 ? null : 2);

            $others = collect();
            $expected = false;
            $count = $rng->getInt(0, 5);
            for ($j = 0; $j < $count; $j++) {
                $oStart = $base->addDays($rng->getInt(0, 28));
                $other = $this->leave(10 + $j, $rng->getInt(2, 4), $oStart, $oStart->addDays($rng->getInt(0, 9)),
                    $statuses[$rng->getInt(0, 2)]);
                $others->push($other);

                // Only Approved requests are passed by callers, but pending ones here check the contract is not relied on.
                if ($target->relief_user_id === null
                    || $other->user_id !== $target->relief_user_id
                    || $other->status !== LeaveStatus::Approved) {
                    continue;
                }

                $s = max($start, $oStart);
                $e = min(CarbonImmutable::parse($target->end_date), CarbonImmutable::parse($other->end_date));
                for ($d = $s; $d->lessThanOrEqualTo($e); $d = $d->addDay()) {
                    if (! $d->isWeekend()) {
                        $expected = true;
                    }
                }
            }

            $approved = $others->filter(fn (LeaveRequest $r) => $r->status === LeaveStatus::Approved)->values();

            $this->assertSame($expected, LeaveConflicts::reliefConflict($target, $approved), $context);
        }
    }
}
