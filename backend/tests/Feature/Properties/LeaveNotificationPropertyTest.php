<?php

namespace Tests\Feature\Properties;

use App\Enums\LeaveAction;
use App\Enums\LeaveType;
use App\Events\LeaveDecided;
use App\Events\LeaveSubmitted;
use App\Listeners\NotifyApplicantOfDecision;
use App\Listeners\NotifyManagersOfSubmission;
use App\Models\LeaveApproval;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveNotification;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveNotificationPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 60;

    private const HTTP_ITERATIONS = 30;

    /** Monday 2030-03-04 in the display timezone (Asia/Kuala_Lumpur). */
    private const NOW = '2030-03-04 02:00:00';

    private const ROLES = ['CEO', 'Admin', 'Staff'];

    /** @var array<int, array{role: string, active: bool}> Oracle of every user created by the test. */
    private array $ledger = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::NOW);
        CarbonImmutable::setTestNow(self::NOW);
        $this->seed(RoleSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /**
     * Feature: tracker-2-leave, Property 18: Notification idempotency and recipient set
     *
     * For random mixes of CEO, Admin and Staff users (some inactive), random Applicants
     * (Managers included) and random operations, handling the event notifies exactly every
     * active Manager other than the Applicant (submission) or the Applicant (approve, reject,
     * clarification, cancellation by a Manager), and nobody for a self-cancel. Handling the
     * same event again, or a freshly loaded copy of it, adds no rows.
     *
     * Validates: Requirements 13.3, 13.4, 13.5
     */
    public function test_listeners_notify_exact_recipient_set_and_are_idempotent(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $submitListener = new NotifyManagersOfSubmission;
        $decisionListener = new NotifyApplicantOfDecision;
        $operations = ['submit', 'approve', 'reject', 'clarify', 'cancel-self', 'cancel-manager'];

        for ($n = 0; $n < 3; $n++) {
            $this->addRandomUser($rng);
        }
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                // Grow and churn the population so the active-Manager set changes between events.
                for ($n = $rng->getInt(0, 2); $n > 0; $n--) {
                    $this->addRandomUser($rng);
                }
                if ($rng->getInt(0, 3) === 0) {
                    $this->toggleRandomUser($rng);
                }

                $ids = array_keys($this->ledger);
                $applicantId = $ids[$rng->getInt(0, count($ids) - 1)];
                $operation = $operations[$rng->getInt(0, count($operations) - 1)];
                $actorId = $this->actorFor($operation, $applicantId, $rng);
                // No other Manager exists to decide: fall back to a submission.
                if ($actorId === null) {
                    $operation = 'submit';
                    $actorId = $applicantId;
                }

                $action = match ($operation) {
                    'submit' => LeaveAction::Submitted,
                    'approve' => LeaveAction::Approved,
                    'reject' => LeaveAction::Rejected,
                    'clarify' => LeaveAction::ClarificationRequested,
                    default => LeaveAction::Cancelled,
                };

                $leave = LeaveRequest::factory()->create(['user_id' => $applicantId]);
                $entry = LeaveApproval::create([
                    'leave_request_id' => $leave->id,
                    'actor_id' => $actorId,
                    'action' => $action,
                ]);

                $expected = match (true) {
                    $operation === 'submit' => $this->activeManagersExcept($applicantId),
                    $operation === 'cancel-self' => [],
                    $operation === 'cancel-manager' && $actorId === $applicantId => [],
                    default => [$applicantId],
                };
                sort($expected);

                $totalBefore = DatabaseNotification::query()->count();
                $deliver = function () use ($operation, $leave, $entry, $submitListener, $decisionListener): void {
                    if ($operation === 'submit') {
                        $submitListener->handle(new LeaveSubmitted($leave, $entry));
                    } else {
                        $decisionListener->handle(new LeaveDecided($leave, $entry));
                    }
                };

                $deliver();
                $this->assertRecipients($entry, $leave, $action, $expected, $totalBefore, 'first delivery');

                foreach ($expected as $recipientId) {
                    $recipient = User::findOrFail($recipientId);
                    $this->assertTrue(LeaveNotification::existsFor($recipient, $action, $entry->id), 'existsFor finds the row');
                    $this->assertFalse(LeaveNotification::existsFor($recipient, $action, $entry->id + 100000), 'existsFor other history id');
                    $other = $action === LeaveAction::Approved ? LeaveAction::Rejected : LeaveAction::Approved;
                    $this->assertFalse(LeaveNotification::existsFor($recipient, $other, $entry->id), 'existsFor other action');
                }

                // Redelivery of the same event, then of a freshly loaded copy (as a retried queue job would).
                $deliver();
                $leave = $leave->fresh();
                $entry = $entry->fresh();
                $deliver();
                $this->assertRecipients($entry, $leave, $action, $expected, $totalBefore, 'redelivery');
            }
        } catch (Throwable $e) {
            $this->fail("Property 18 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * Feature: tracker-2-leave, Property 18: Notification idempotency and recipient set (HTTP transitions)
     *
     * For a random follow-up after a submission (update, approve, reject, clarification,
     * self-cancel, Manager cancel), each transition dispatches exactly one matching event
     * outside the controller's transaction, carrying the new history entry; update dispatches
     * nothing; and the resulting notifications reach the expected recipients only.
     *
     * Validates: Requirements 13.1, 13.2, 13.3, 13.4, 13.5, 16.6
     */
    public function test_http_transitions_dispatch_events_after_commit(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->withoutMiddleware(ThrottleRequests::class);

        $admin = $this->userWithRole('Admin', true);
        $ceo = $this->userWithRole('CEO', true);
        $this->userWithRole('Admin', false);
        $managers = [$admin, $ceo];

        /** @var list<array{class: string, action: LeaveAction, leave: int, history: int, level: int}> $dispatched */
        $dispatched = [];
        Event::listen([LeaveSubmitted::class, LeaveDecided::class], function (LeaveSubmitted|LeaveDecided $event) use (&$dispatched): void {
            $dispatched[] = [
                'class' => $event::class,
                'action' => $event->historyEntry->action,
                'leave' => $event->leave->id,
                'history' => $event->historyEntry->id,
                'level' => DB::transactionLevel(),
            ];
        });
        // RefreshDatabase wraps the test in a transaction; "after commit" means back at this level.
        $baseLevel = DB::transactionLevel();
        $followUps = ['update', 'approve', 'reject', 'clarify', 'cancel-self', 'cancel-manager'];
        $i = 0;

        try {
            for ($i = 0; $i < self::HTTP_ITERATIONS; $i++) {
                $applicant = $this->userWithRole('Staff', true);
                $from = CarbonImmutable::parse('2030-04-01')->addWeeks($rng->getInt(0, 30))->toDateString();
                $payload = ['type' => LeaveType::Unpaid->value, 'period' => 'Full', 'from' => $from, 'to' => $from, 'reason' => 'Trip'];

                $dispatched = [];
                $leaveId = $this->actingAs($applicant)->postJson('/api/v1/leaves', $payload)->assertCreated()->json('data.id');
                $submitted = LeaveApproval::query()->where('leave_request_id', $leaveId)->sole();
                $this->assertSame([[
                    'class' => LeaveSubmitted::class, 'action' => LeaveAction::Submitted,
                    'leave' => $leaveId, 'history' => $submitted->id, 'level' => $baseLevel,
                ]], $dispatched, 'store dispatches LeaveSubmitted after commit');
                $this->assertEqualsCanonicalizing(
                    [$admin->id, $ceo->id],
                    $this->recipientsOf($submitted->id),
                    'submission reaches active Managers only'
                );

                $followUp = $followUps[$rng->getInt(0, count($followUps) - 1)];
                $manager = $managers[$rng->getInt(0, 1)];
                [$actor, $method, $path, $body, $action] = match ($followUp) {
                    'update' => [$applicant, 'putJson', '', $payload + ['notes' => 'Edited'], null],
                    'approve' => [$manager, 'postJson', '/approve', [], LeaveAction::Approved],
                    'reject' => [$manager, 'postJson', '/reject', ['note' => 'No cover'], LeaveAction::Rejected],
                    'clarify' => [$manager, 'postJson', '/request-clarification', ['note' => 'Which days?'], LeaveAction::ClarificationRequested],
                    'cancel-self' => [$applicant, 'postJson', '/cancel', [], LeaveAction::Cancelled],
                    'cancel-manager' => [$manager, 'postJson', '/cancel', [], LeaveAction::Cancelled],
                };

                $dispatched = [];
                $this->actingAs($actor)->{$method}("/api/v1/leaves/{$leaveId}{$path}", $body)->assertOk();

                if ($action === null) {
                    $this->assertSame([], $dispatched, 'update dispatches nothing');

                    continue;
                }

                $entry = LeaveApproval::query()->where('leave_request_id', $leaveId)->latest('id')->firstOrFail();
                $this->assertSame([[
                    'class' => LeaveDecided::class, 'action' => $action,
                    'leave' => $leaveId, 'history' => $entry->id, 'level' => $baseLevel,
                ]], $dispatched, "$followUp dispatches LeaveDecided after commit");
                $this->assertSame(
                    $followUp === 'cancel-self' ? [] : [$applicant->id],
                    $this->recipientsOf($entry->id),
                    "$followUp recipients"
                );
            }
        } catch (Throwable $e) {
            $this->fail("Property 18 (HTTP) failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * @param  list<int>  $expected
     */
    private function assertRecipients(LeaveApproval $entry, LeaveRequest $leave, LeaveAction $action, array $expected, int $totalBefore, string $label): void
    {
        $this->assertSame($expected, $this->recipientsOf($entry->id), "$label: recipient set");
        $this->assertSame($totalBefore + count($expected), DatabaseNotification::query()->count(), "$label: no stray or duplicate rows");

        foreach ($this->notificationsFor($entry->id) as $row) {
            $this->assertSame(['leave_id' => $leave->id, 'action' => $action->value, 'history_id' => $entry->id], $row->data, "$label: payload");
            $this->assertSame((new User)->getMorphClass(), $row->notifiable_type, "$label: notifiable type");
        }
    }

    /**
     * Sorted recipient ids, read by decoding the payload in PHP so the oracle does not share the
     * JSON-path query used by LeaveNotification::existsFor.
     *
     * @return list<int>
     */
    private function recipientsOf(int $historyId): array
    {
        $ids = $this->notificationsFor($historyId)->map(fn (DatabaseNotification $n) => (int) $n->notifiable_id)->all();
        sort($ids);

        return array_values($ids);
    }

    /** @return Collection<int, DatabaseNotification> */
    private function notificationsFor(int $historyId): Collection
    {
        return DatabaseNotification::query()->where('type', 'leave')->get()
            ->filter(fn (DatabaseNotification $n) => ($n->data['history_id'] ?? null) === $historyId)
            ->values();
    }

    /** @return list<int> */
    private function activeManagersExcept(int $applicantId): array
    {
        return array_keys(array_filter(
            $this->ledger,
            fn (array $u, int $id) => $u['active'] && $u['role'] !== 'Staff' && $id !== $applicantId,
            ARRAY_FILTER_USE_BOTH
        ));
    }

    private function actorFor(string $operation, int $applicantId, Randomizer $rng): ?int
    {
        if (in_array($operation, ['submit', 'cancel-self'], true)) {
            return $applicantId;
        }

        // Any Manager may act (active or not); a Manager Applicant may also cancel their own leave.
        $candidates = array_keys(array_filter(
            $this->ledger,
            fn (array $u, int $id) => $u['role'] !== 'Staff' && ($id !== $applicantId || $operation === 'cancel-manager'),
            ARRAY_FILTER_USE_BOTH
        ));

        return $candidates === [] ? null : $candidates[$rng->getInt(0, count($candidates) - 1)];
    }

    private function addRandomUser(Randomizer $rng): void
    {
        $role = self::ROLES[$rng->getInt(0, count(self::ROLES) - 1)];
        $active = $rng->getInt(0, 3) !== 0;
        $this->userWithRole($role, $active);
    }

    private function toggleRandomUser(Randomizer $rng): void
    {
        $ids = array_keys($this->ledger);
        $id = $ids[$rng->getInt(0, count($ids) - 1)];
        $this->ledger[$id]['active'] = ! $this->ledger[$id]['active'];
        User::whereKey($id)->update(['is_active' => $this->ledger[$id]['active']]);
    }

    private function userWithRole(string $role, bool $active): User
    {
        $user = User::factory()->create(['is_active' => $active]);
        $user->assignRole($role);
        $this->ledger[$user->id] = ['role' => $role, 'active' => $active];

        return $user;
    }
}
