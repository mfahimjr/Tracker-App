<?php

namespace Tests\Feature;

use App\Enums\LeaveAction;
use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\LeaveConflicts;
use App\Support\LeaveDays;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Database\Seeders\DemoSeeder;
use Database\Seeders\OperationsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Seeded leave meets spec 15: the demo cases (15.1, 15.2, 15.4, 15.5, 15.7), a consistent history (15.6) and fictional details (15.8). */
class OperationsSeederLeaveTest extends TestCase
{
    use RefreshDatabase;

    /** Spec 15.8: the only reasons, notes and attachment names seeded leave may carry. None is a real medical detail. */
    private const FICTIONAL_REASONS = [
        null,
        'Family trip', 'Personal matters', 'Wedding in the family', 'Year-end holiday', 'Moving house',
        'Medical appointment', 'Unwell, clinic visit', 'Follow-up check-up',
        'Extended family visit', 'Personal study leave',
        'Replacement for weekend client event', 'Replacement for Lunch&Learn on Saturday',
    ];

    private const FICTIONAL_NOTES = [null, 'Clashes with a client deadline. Please pick other dates.'];

    private const FICTIONAL_ATTACHMENT_NAMES = [null, 'medical-slip-demo.pdf'];

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, array{string}> UTC instants; Kuala Lumpur is UTC+8 */
    public static function seedDates(): array
    {
        return [
            'mid-year Wednesday' => ['2026-06-17 07:00:00'],
            'Wednesday before year end' => ['2026-12-30 04:00:00'],
            'Saturday 1 January' => ['2028-01-01 04:00:00'],
            'Sunday 31 December' => ['2028-12-31 04:00:00'],
        ];
    }

    /**
     * Validates: Requirements 15.1, 15.2 (also 15.3 to 15.5 and 15.7). Leave goes only to seeded users,
     * even with another Staff account in the database, and starts within the seeding window, so each
     * seed date moves it. Leave today and in the next 14 days must be Approved: the Roster lists Approved
     * leave (spec 10.3) and the summary lists Approved leave starting after today (spec 10.1).
     */
    #[DataProvider('seedDates')]
    public function test_seeded_leave_meets_the_demo_guarantees(string $now): void
    {
        // A Staff account added after the demo users, so a seeder that lost its example.com filter could draw it as an applicant.
        $this->seedAt($now, fn () => User::factory()->create(['email' => 'existing.staff@tracker.test'])->assignRole('Staff'));

        // Model dates are midnight in the app timezone (UTC) and Carbon compares instants, so today's
        // display-timezone date is rebuilt at UTC midnight, as LeaveRequestController::availability() does.
        $today = CarbonImmutable::createFromFormat('!Y-m-d', CarbonImmutable::now(config('app.display_timezone'))->toDateString());
        $all = LeaveRequest::with('user')->get();
        $holding = $all->whereIn('status', [LeaveStatus::Pending, LeaveStatus::Approved])->values();
        $approved = $all->where('status', LeaveStatus::Approved);

        $this->assertCount(60, $all);
        $this->assertEqualsCanonicalizing(LeaveType::cases(), $all->pluck('type')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(LeavePeriod::cases(), $all->pluck('period')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(LeaveStatus::cases(), $all->pluck('status')->unique()->values()->all());

        foreach ($all as $leave) {
            $this->assertStringEndsWith('@example.com', $leave->user->email, "Leave {$leave->id}: applicant");
            $this->assertTrue($leave->start_date->betweenIncluded($today->subDays(60), $today->addDays(45)), "Leave {$leave->id}: starts on {$leave->start_date->toDateString()}, outside 60 days before to 45 days after today");
            $this->assertSame($leave->start_date->year, $leave->end_date->year);
            $this->assertGreaterThan(0, LeaveDays::count($leave->start_date, $leave->end_date, $leave->period));
            $this->assertEquals(LeaveDays::count($leave->start_date, $leave->end_date, $leave->period), (float) $leave->days);
        }

        $this->assertTrue($approved->contains(fn (LeaveRequest $l) => $l->start_date->lte($today) && $l->end_date->gte($today)), 'No Approved leave covers today');
        $this->assertTrue($approved->contains(fn (LeaveRequest $l) => $l->start_date->gt($today) && $l->start_date->lte($today->addDays(14))), 'No Approved leave starts in the next 14 days');

        // Own holding requests never share a day, and capped types stay within entitlement.
        foreach ($holding->groupBy('user_id') as $userId => $rows) {
            $days = $rows->flatMap(fn (LeaveRequest $l) => collect(range(0, $l->start_date->diffInDays($l->end_date)))
                ->map(fn ($n) => $l->start_date->copy()->addDays($n)->toDateString()));
            $this->assertSame($days->count(), $days->unique()->count());

            foreach ($rows->groupBy(fn (LeaveRequest $l) => $l->start_date->year.'|'.$l->type->value) as $key => $group) {
                [$year, $type] = explode('|', $key);
                $cap = LeaveEntitlement::where(['user_id' => $userId, 'year' => $year, 'type' => $type])->value('days')
                    ?? LeaveEntitlement::DEFAULTS[$type] ?? null;
                if ($cap !== null) {
                    $this->assertLessThanOrEqual((float) $cap, $group->sum(fn (LeaveRequest $l) => (float) $l->days));
                }
            }
        }

        $threshold = (int) config('leave.staffing_threshold');
        $days = LeaveConflicts::availability($holding, $today->subDays(70), $today->addDays(60), 30, $threshold);
        $this->assertNotEmpty(array_filter($days, fn (array $d) => $d['conflict']));

        $this->assertTrue($holding->where('status', LeaveStatus::Pending)
            ->contains(fn (LeaveRequest $l) => LeaveConflicts::overlapsFor($l, $holding) !== []));
    }

    /**
     * Spec 15.6: every seeded history is one the live API could have written. Replaying it from a
     * single Submitted entry, each entry is allowed by the status before it (spec 3 to 5) and comes
     * from a user LeaveRequestPolicy allows, and the last one leaves the stored status. decided_by
     * and decided_at mirror the Approved or Rejected entry, and stay empty otherwise, because
     * LeaveRequestController::cancel does not set them. No entry predates the request or follows now.
     */
    #[DataProvider('seedDates')]
    public function test_seeded_history_follows_the_leave_workflow_and_matches_the_status(string $now): void
    {
        $this->seedAt($now);
        $managerIds = User::role(['CEO', 'Admin'])->pluck('id');

        $leaves = LeaveRequest::with('history')->orderBy('id')->get();

        $this->assertNotEmpty($leaves);
        foreach ($leaves as $leave) {
            $label = "Leave {$leave->id} ({$leave->status->value})";
            $status = null;
            $decision = null;
            $previousAt = $leave->created_at;

            foreach ($leave->history as $entry) {
                $action = $entry->action->value;
                $byApplicant = $entry->actor_id === $leave->user_id;
                $byManager = $managerIds->contains($entry->actor_id);
                $byDecider = $byManager && ! $byApplicant;
                // Per action: the statuses it may follow (null: no request yet), the status it leaves,
                // whether this actor may write it, and whether it needs a note (spec 5.5, 5.6).
                [$after, $next, $allowed, $needsNote] = match ($entry->action) {
                    LeaveAction::Submitted => [[null], LeaveStatus::Pending, $byApplicant || $byManager, false],
                    LeaveAction::Updated => [[LeaveStatus::Pending], LeaveStatus::Pending, $byApplicant, false],
                    LeaveAction::ClarificationRequested => [[LeaveStatus::Pending], LeaveStatus::Pending, $byDecider, true],
                    LeaveAction::Approved => [[LeaveStatus::Pending], LeaveStatus::Approved, $byDecider, false],
                    LeaveAction::Rejected => [[LeaveStatus::Pending], LeaveStatus::Rejected, $byDecider, true],
                    LeaveAction::Cancelled => [[LeaveStatus::Pending, LeaveStatus::Approved], LeaveStatus::Cancelled, $byApplicant || $byManager, false],
                };

                $this->assertContains($status, $after, "$label: $action cannot follow ".($status?->value ?? 'nothing'));
                $this->assertTrue($allowed, "$label: user {$entry->actor_id} may not write $action");
                $this->assertTrue(! $needsNote || filled($entry->note), "$label: $action has no note");
                $this->assertTrue($entry->created_at->betweenIncluded($previousAt, now()), "$label: $action at {$entry->created_at} is before {$previousAt} or after now");

                $status = $next;
                $previousAt = $entry->created_at;
                if ($entry->action === LeaveAction::Approved || $entry->action === LeaveAction::Rejected) {
                    $decision = $entry;
                }
            }

            $this->assertSame($leave->status, $status, "$label: the history ends in another status");
            $this->assertSame($decision?->actor_id, $leave->decided_by, "$label: decided_by");
            $this->assertSame($decision?->created_at->toDateTimeString(), $leave->decided_at?->toDateTimeString(), "$label: decided_at");
        }
    }

    /** Spec 15.8: free text comes from fixed fictional lists, and no Attachment file is stored for any request. */
    public function test_seeded_leave_uses_only_fictional_text_and_stores_no_attachment_file(): void
    {
        $this->seedAt('2026-06-17 07:00:00');

        $leaves = LeaveRequest::with('history')->get();

        $this->assertNotEmpty($leaves);
        foreach ($leaves as $leave) {
            $this->assertContains($leave->reason, self::FICTIONAL_REASONS, "Leave {$leave->id}: reason");
            $this->assertContains($leave->notes, self::FICTIONAL_NOTES, "Leave {$leave->id}: notes");
            $this->assertContains($leave->attachment_name, self::FICTIONAL_ATTACHMENT_NAMES, "Leave {$leave->id}: attachment name");
            // The name is a label only: with no stored file there is no content, and the download endpoint answers 404 (spec 11.7).
            $this->assertNull($leave->attachment_path, "Leave {$leave->id}: attachment path");
            foreach ($leave->history as $entry) {
                $this->assertContains($entry->note, self::FICTIONAL_NOTES, "Leave {$leave->id}: {$entry->action->value} note");
            }
        }
    }

    /** $beforeOperations runs between DemoSeeder and OperationsSeeder, as on a database seeded before OperationsSeeder existed (see DatabaseSeeder). */
    private function seedAt(string $now, ?Closure $beforeOperations = null): void
    {
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
        $this->seed([RoleSeeder::class, DemoSeeder::class]);
        if ($beforeOperations !== null) {
            $beforeOperations();
        }
        $this->seed(OperationsSeeder::class);
    }
}
