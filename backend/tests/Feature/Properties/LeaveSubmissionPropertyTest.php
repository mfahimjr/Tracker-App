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

class LeaveSubmissionPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-leave, Property 2: Submission creates a well-formed Pending request with a Submitted history entry
     *
     * For random actors (Staff for self, Admin or CEO for self or on behalf of Staff), leave
     * types, periods and weekday-starting date ranges, a created request is Pending, belongs to
     * the resolved Applicant, stores days equal to LeaveDays::count, and has exactly one
     * Submitted history entry whose actor is the authenticated user.
     *
     * Validates: Requirements 2.1, 2.2, 2.3, 2.5
     */
    public function test_submission_creates_pending_request_with_single_submitted_history_entry(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        // Spec 12.6 allows 30 writes a minute; the property needs more than that.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seed(RoleSeeder::class);
        $types = LeaveType::cases();
        $periods = LeavePeriod::cases();
        $roles = ['Staff', 'Admin', 'CEO'];
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $actorRole = $roles[$rng->getInt(0, count($roles) - 1)];
                $actor = $this->userWithRole($actorRole);
                $onBehalf = $actorRole !== 'Staff' && $rng->getInt(0, 1) === 1;
                $applicant = $onBehalf ? $this->userWithRole('Staff') : $actor;

                $type = $types[$rng->getInt(0, count($types) - 1)];
                $period = $periods[$rng->getInt(0, count($periods) - 1)];

                // Start on a weekday in 2030 so the request is bookable; AM/PM stay on one day.
                $start = CarbonImmutable::parse('2030-01-01')->addDays($rng->getInt(0, 300));
                while ($start->isWeekend()) {
                    $start = $start->addDay();
                }
                $end = $period === LeavePeriod::Full ? $start->addDays($rng->getInt(0, 4)) : $start;
                if ($end->year !== $start->year) {
                    $end = $start;
                }

                $payload = [
                    'type' => $type->value,
                    'period' => $period->value,
                    'from' => $start->toDateString(),
                    'to' => $end->toDateString(),
                    'reason' => 'Reason '.$rng->getInt(1, 1000),
                ];
                if ($onBehalf) {
                    $payload['user_id'] = $applicant->id;
                }

                $id = $this->actingAs($actor)->postJson('/api/v1/leaves', $payload)
                    ->assertCreated()->json('data.id');

                $leave = LeaveRequest::findOrFail($id);
                $this->assertSame(LeaveStatus::Pending, $leave->status, 'status');
                $this->assertSame($applicant->id, $leave->user_id, 'applicant');
                $this->assertEqualsWithDelta(
                    LeaveDays::count($leave->start_date, $leave->end_date, $leave->period),
                    (float) $leave->days,
                    0.001,
                    'days'
                );

                $history = $leave->history()->get();
                $this->assertCount(1, $history, 'history count');
                $this->assertSame(LeaveAction::Submitted, $history[0]->action);
                $this->assertSame($actor->id, $history[0]->actor_id, 'history actor');
            }
        } catch (Throwable $e) {
            $this->fail("Property 2 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
