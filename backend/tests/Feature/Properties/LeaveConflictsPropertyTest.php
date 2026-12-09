<?php

namespace Tests\Feature\Properties;

use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Support\LeaveConflicts;
use Carbon\CarbonImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveConflictsPropertyTest extends TestCase
{
    private const ITERATIONS = 200;

    /**
     * Feature: tracker-2-leave, Property 14: Staffing_Conflict and overlap groups match their definitions
     *
     * For random sets of holding requests across several applicants and a random threshold, a day is a
     * Staffing_Conflict iff the distinct applicants holding a request that day exceed the threshold, and
     * two requests of different applicants share an overlap group iff they share a day. Weekends are not
     * working days (see the LeaveConflicts docblock), so they never count towards either rule.
     *
     * Validates: Requirements 9.4, 9.5, 9.6
     */
    public function test_staffing_conflicts_and_overlap_groups_match_their_definitions(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));
        $origin = CarbonImmutable::parse('2030-03-01');
        $span = 28;
        $from = $origin;
        $to = $origin->addDays($span - 1);

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $requests = [];
                $count = $rng->getInt(0, 12);
                for ($id = 1; $id <= $count; $id++) {
                    $start = $rng->getInt(0, $span - 1);
                    $end = min($span - 1, $start + $rng->getInt(0, 6));
                    $requests[] = (new LeaveRequest)->forceFill([
                        'id' => $id,
                        'user_id' => $rng->getInt(1, 5),
                        'start_date' => $origin->addDays($start)->toDateString(),
                        'end_date' => $origin->addDays($end)->toDateString(),
                        'status' => $rng->getInt(0, 1) === 0 ? LeaveStatus::Pending : LeaveStatus::Approved,
                    ]);
                }
                $holding = collect($requests);
                $threshold = $rng->getInt(0, 4);

                // Oracle: working days each request occupies.
                $occupied = [];
                foreach ($requests as $r) {
                    $days = [];
                    for ($d = CarbonImmutable::parse($r->start_date); $d->lessThanOrEqualTo(CarbonImmutable::parse($r->end_date)); $d = $d->addDay()) {
                        if (! $d->isWeekend()) {
                            $days[$d->toDateString()] = true;
                        }
                    }
                    $occupied[$r->id] = $days;
                }

                $availability = LeaveConflicts::availability($holding, $from, $to, 5, $threshold);
                $groups = LeaveConflicts::overlapGroups($holding, $from, $to);

                $expectedGroupDates = [];
                for ($d = $from; $d->lessThanOrEqualTo($to); $d = $d->addDay()) {
                    $key = $d->toDateString();
                    $applicants = [];
                    foreach ($requests as $r) {
                        if (isset($occupied[$r->id][$key])) {
                            $applicants[$r->user_id] = true;
                        }
                    }
                    $this->assertSame(count($applicants) > $threshold, $availability[$key]['conflict'], "conflict mismatch on {$key}");
                    if (count($applicants) >= 2) {
                        $expectedGroupDates[] = $key;
                    }
                }
                $this->assertSame($expectedGroupDates, array_column($groups, 'date'));

                $grouped = [];
                foreach ($groups as $group) {
                    foreach ($group['requests'] as $a) {
                        foreach ($group['requests'] as $b) {
                            $grouped[$a][$b] = true;
                        }
                    }
                }
                foreach ($requests as $a) {
                    foreach ($requests as $b) {
                        if ($a->user_id === $b->user_id) {
                            continue;
                        }
                        $share = array_intersect_key($occupied[$a->id], $occupied[$b->id]) !== [];
                        $this->assertSame($share, isset($grouped[$a->id][$b->id]), "pair {$a->id}/{$b->id} grouping mismatch");
                    }
                }
            }
        } catch (Throwable $e) {
            fwrite(STDERR, "\nProperty 14 failed at iteration {$i} (seed {$seed})\n");
            throw $e;
        }
    }
}
