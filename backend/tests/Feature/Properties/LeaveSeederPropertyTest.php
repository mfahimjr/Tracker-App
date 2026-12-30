<?php

namespace Tests\Feature\Properties;

use App\Enums\LeaveAction;
use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Models\LeaveApproval;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\LeaveDays;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Seeders\DemoSeeder;
use Database\Seeders\OperationsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveSeederPropertyTest extends TestCase
{
    use RefreshDatabase;

    /** Each iteration seeds leave twice, and one OperationsSeeder run takes most of a second. */
    private const ITERATIONS = 12;

    /** UTC instant the roles and demo users are seeded at. Leave is seeded at the drawn instants. */
    private const USERS_SEEDED_AT = '2026-06-17 07:00:00';

    /** Status => the history entry that leaves a request in it (spec 15.6). */
    private const CLOSING_ACTION = [
        'Approved' => LeaveAction::Approved,
        'Rejected' => LeaveAction::Rejected,
        'Cancelled' => LeaveAction::Cancelled,
    ];

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /**
     * Feature: tracker-2-leave, Property 20: Seeder determinism and structural invariants
     *
     * At random seeding instants (near New Year, on a weekend or anywhere in the year, at or near
     * midnight in the display timezone or at any time), every seeded request ends on or after its
     * start in the same calendar year, is AM or PM only on a single day and holds the days LeaveDays
     * gives. Its history starts with Submitted and ends with the entry of a closed status, a Pending
     * history has no closing entry, and decided_by and decided_at come from the Approved or Rejected
     * entry. No applicant holds a calendar day twice, and the days an applicant holds of a capped type
     * stay within that year's entitlement. Seeding again at the same instant gives the same requests
     * and history entries, field for field and in the same order.
     *
     * DemoSeeder runs once: OperationsSeeder builds leave from its users only, which do not depend on
     * the date. Each leave seeding runs in a savepoint that is rolled back, so every run starts from
     * the same database.
     *
     * Validates: Requirements 15.3, 15.4, 15.5, 15.6, 15.9
     */
    public function test_seeded_leave_is_valid_and_identical_on_a_second_run_at_any_instant(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));
        $tz = config('app.display_timezone');
        $this->freezeAt(CarbonImmutable::parse(self::USERS_SEEDED_AT, 'UTC'));
        $this->seed([RoleSeeder::class, DemoSeeder::class]);
        $i = 0;
        $at = '';

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $now = $this->drawInstant($rng, $tz);
                $at = sprintf('%s UTC (%s in %s)', $now->toDateTimeString(), $now->setTimezone($tz)->format('l Y-m-d H:i:s'), $tz);
                $this->freezeAt($now);

                $first = $this->seedAndSnapshot($now, checkInvariants: true);
                $second = $this->seedAndSnapshot($now, checkInvariants: false);

                $this->assertSame($first, $second, 'A second run at the same instant seeded other leave or history');
            }
        } catch (Throwable $e) {
            fwrite(STDERR, "\nProperty 20 failed at iteration {$i} (seed {$seed}), seeding at {$at}\n");

            throw $e;
        }
    }

    /**
     * A UTC instant whose date in the display timezone is within a week of New Year, a Saturday or
     * Sunday, or any day of the year, at the first or last second of that day, within half an hour
     * of either midnight, or at any time.
     */
    private function drawInstant(Randomizer $rng, string $tz): CarbonImmutable
    {
        $newYear = CarbonImmutable::create($rng->getInt(2026, 2035), 1, 1, 0, 0, 0, $tz);
        $kind = $rng->getInt(0, 2);
        if ($kind === 0) {
            $date = $newYear->addDays($rng->getInt(-7, 6));
        } elseif ($kind === 1) {
            $date = $newYear->addDays($rng->getInt(0, 364));
            $date = $date->addDays(6 - $date->dayOfWeek + $rng->getInt(0, 1));
        } else {
            $date = $newYear->addDays($rng->getInt(0, $newYear->daysInYear - 1));
        }

        $second = match ($rng->getInt(0, 2)) {
            0 => $rng->getInt(0, 1) === 0 ? 0 : 86399,
            1 => $rng->getInt(0, 1) === 0 ? $rng->getInt(0, 1799) : $rng->getInt(84600, 86399),
            default => $rng->getInt(0, 86399),
        };

        return $date->setTime(intdiv($second, 3600), intdiv($second % 3600, 60), $second % 60)->utc();
    }

    private function freezeAt(CarbonImmutable $now): void
    {
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
    }

    /**
     * Seeds leave in a savepoint, optionally checks it, and returns its snapshot before rolling back.
     *
     * @return array{leave: list<array<string, mixed>>, history: list<array<string, mixed>>}
     */
    private function seedAndSnapshot(CarbonImmutable $now, bool $checkInvariants): array
    {
        DB::beginTransaction();

        try {
            $this->seed(OperationsSeeder::class);
            if ($checkInvariants) {
                $this->assertStructuralInvariants();
            }

            return $this->snapshot($now);
        } finally {
            DB::rollBack();
        }
    }

    /** Spec 15.3 to 15.6 on the seeded leave. */
    private function assertStructuralInvariants(): void
    {
        $leaves = LeaveRequest::query()->with('history')->orderBy('id')->get();
        $entitled = [];
        foreach (LeaveEntitlement::query()->get() as $row) {
            $entitled[$row->user_id][$row->year][$row->type->value] = (float) $row->days;
        }

        $this->assertNotEmpty($leaves, 'No leave was seeded');

        foreach ($leaves as $leave) {
            $label = sprintf(
                'Leave %d (%s %s %s, %s to %s)', $leave->id, $leave->status->value, $leave->type->value,
                $leave->period->value, $leave->start_date->toDateString(), $leave->end_date->toDateString(),
            );

            $this->assertTrue($leave->end_date->greaterThanOrEqualTo($leave->start_date), "{$label} ends before it starts");
            $this->assertSame($leave->start_date->year, $leave->end_date->year, "{$label} spans two calendar years");
            if ($leave->period !== LeavePeriod::Full) {
                $this->assertSame($leave->start_date->toDateString(), $leave->end_date->toDateString(), "{$label} is a half day over several days");
            }
            $this->assertSame(LeaveDays::count($leave->start_date, $leave->end_date, $leave->period), (float) $leave->days, "{$label} days");

            $this->assertSame(LeaveAction::Submitted, $leave->history->first()?->action, "{$label} history does not start with Submitted");
            if ($leave->status === LeaveStatus::Pending) {
                $closing = $leave->history->filter(fn (LeaveApproval $entry) => in_array($entry->action, self::CLOSING_ACTION, true));
                $this->assertCount(0, $closing, "{$label} is Pending but its history closes it");
            } else {
                $this->assertSame(self::CLOSING_ACTION[$leave->status->value], $leave->history->last()->action, "{$label} history ends with another action");
            }
            $decision = $leave->history->last(fn (LeaveApproval $entry) => $entry->action === LeaveAction::Approved || $entry->action === LeaveAction::Rejected);
            $this->assertSame($decision?->actor_id, $leave->decided_by, "{$label} decided_by");
            $this->assertSame($decision?->created_at->toDateTimeString(), $leave->decided_at?->toDateTimeString(), "{$label} decided_at");
        }

        $holding = $leaves->filter(fn (LeaveRequest $l) => $l->status === LeaveStatus::Pending || $l->status === LeaveStatus::Approved);
        foreach ($holding->groupBy('user_id') as $userId => $own) {
            // Spec 15.4: no calendar day held twice, so an AM and a PM on one day clash too.
            $heldBy = [];
            $held = [];
            foreach ($own as $leave) {
                for ($day = $leave->start_date->toImmutable(); $day->lessThanOrEqualTo($leave->end_date); $day = $day->addDay()) {
                    $date = $day->toDateString();
                    $this->assertArrayNotHasKey($date, $heldBy, "User {$userId} holds leave ".($heldBy[$date] ?? '')." and {$leave->id} on {$date}");
                    $heldBy[$date] = $leave->id;
                }
                $year = $leave->start_date->year;
                $type = $leave->type->value;
                $held[$year][$type] = ($held[$year][$type] ?? 0.0) + (float) $leave->days;
            }

            // Spec 15.5: stored entitlement for the year, else the default. Unpaid has no cap.
            foreach ($held as $year => $byType) {
                foreach ($byType as $type => $days) {
                    $cap = $entitled[$userId][$year][$type] ?? LeaveEntitlement::DEFAULTS[$type] ?? null;
                    if ($cap !== null) {
                        $this->assertLessThanOrEqual($cap, $days, "User {$userId} holds {$days} {$type} days in {$year} against an entitlement of {$cap}");
                    }
                }
            }
        }
    }

    /**
     * The leave requests and history entries in id order, with users by email, dates as days from
     * today and timestamps as seconds from now, so two runs compare without their ids.
     *
     * @return array{leave: list<array<string, mixed>>, history: list<array<string, mixed>>}
     */
    private function snapshot(CarbonImmutable $now): array
    {
        $emails = User::query()->pluck('email', 'id');
        $who = fn ($id): ?string => $id === null ? null : $emails[$id];
        $today = CarbonImmutable::parse($now->setTimezone(config('app.display_timezone'))->toDateString(), 'UTC');
        $daysFromToday = fn (CarbonInterface $date): int => (int) $today->diffInDays(CarbonImmutable::parse($date->toDateString(), 'UTC'));
        $secondsFromNow = fn (?CarbonInterface $at): ?int => $at === null ? null : $at->getTimestamp() - $now->getTimestamp();

        $leaves = LeaveRequest::query()->orderBy('id')->get();
        $position = $leaves->pluck('id')->flip();

        return [
            'leave' => $leaves->map(fn (LeaveRequest $l): array => [
                'applicant' => $who($l->user_id),
                'type' => $l->type->value,
                'period' => $l->period->value,
                'status' => $l->status->value,
                'start' => $daysFromToday($l->start_date),
                'end' => $daysFromToday($l->end_date),
                'days' => $l->days,
                'reason' => $l->reason,
                'notes' => $l->notes,
                'attachment_name' => $l->attachment_name,
                'attachment_path' => $l->attachment_path,
                'relief' => $who($l->relief_user_id),
                'decider' => $who($l->decided_by),
                'decided_at' => $secondsFromNow($l->decided_at),
                'created_at' => $secondsFromNow($l->created_at),
                'updated_at' => $secondsFromNow($l->updated_at),
            ])->all(),
            'history' => LeaveApproval::query()->orderBy('id')->get()->map(fn (LeaveApproval $entry): array => [
                'leave' => $position[$entry->leave_request_id],
                'action' => $entry->action->value,
                'actor' => $who($entry->actor_id),
                'note' => $entry->note,
                'at' => $secondsFromNow($entry->created_at),
            ])->all(),
        ];
    }
}
