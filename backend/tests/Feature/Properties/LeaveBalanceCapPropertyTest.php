<?php

namespace Tests\Feature\Properties;

use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveEntitlement;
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

class LeaveBalanceCapPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    private const NOW = '2030-03-04 02:00:00';

    /** Monday. Prior requests sit on single days from here, one per week, so they never overlap the candidate. */
    private const EXISTING_START = '2030-03-11';

    /** Monday well after every prior request. The candidate starts here. */
    private const CANDIDATE_START = '2030-09-02';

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
     * Feature: tracker-2-leave, Property 5: Balance cap is enforced for capped types only
     *
     * For an Applicant with a random Entitlement (stored or default) and random prior Leave_Requests
     * of the type and year, a new request of a capped type (Annual, Medical, Replacement) is accepted
     * if and only if its Leave_Days do not exceed the remaining Balance (Entitlement minus Approved
     * minus Pending). An Unpaid request is always accepted.
     *
     * Validates: Requirements 2.12, 2.13
     */
    public function test_balance_cap_is_enforced_for_capped_types_only(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        // Spec 12.6 allows 30 writes a minute; the property needs more than that.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seed(RoleSeeder::class);
        $types = LeaveType::cases();
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $user = User::factory()->create(['is_active' => true]);
                $user->assignRole('Staff');

                $type = $types[$rng->getInt(0, count($types) - 1)];
                $capped = $type !== LeaveType::Unpaid;

                $entitlement = $capped ? (float) LeaveEntitlement::DEFAULTS[$type->value] : null;
                if ($capped && $rng->getInt(0, 1) === 1) {
                    $entitlement = $rng->getInt(0, 20) / 2;
                    LeaveEntitlement::create([
                        'user_id' => $user->id,
                        'year' => 2030,
                        'type' => $type,
                        'days' => $entitlement,
                    ]);
                }

                $holding = 0.0;
                foreach (range(0, $rng->getInt(0, 4)) as $n) {
                    if ($n === 0 && $rng->getInt(0, 1) === 0) {
                        continue;
                    }
                    $days = $rng->getInt(1, 8) / 2;
                    $status = [LeaveStatus::Pending, LeaveStatus::Approved, LeaveStatus::Rejected, LeaveStatus::Cancelled][$rng->getInt(0, 3)];
                    $date = CarbonImmutable::parse(self::EXISTING_START)->addWeeks($n)->addDays($rng->getInt(0, 4))->toDateString();
                    LeaveRequest::factory()->create([
                        'user_id' => $user->id,
                        'type' => $type,
                        'period' => LeavePeriod::Full,
                        'start_date' => $date,
                        'end_date' => $date,
                        'days' => $days,
                        'status' => $status,
                    ]);
                    if (in_array($status, [LeaveStatus::Pending, LeaveStatus::Approved], true)) {
                        $holding += $days;
                    }
                }

                [$period, $from, $to, $candidateDays] = $this->randomCandidate($rng);

                $response = $this->actingAs($user)->postJson('/api/v1/leaves', [
                    'type' => $type->value,
                    'period' => $period->value,
                    'from' => $from,
                    'to' => $to,
                ]);

                if (! $capped || $candidateDays <= $entitlement - $holding) {
                    $response->assertCreated();
                } else {
                    $response->assertUnprocessable()->assertJsonValidationErrors('type');
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 5 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * A Full range of 1 to 5 weekdays from the Monday, or a single AM/PM half day.
     *
     * @return array{0: LeavePeriod, 1: string, 2: string, 3: float}
     */
    private function randomCandidate(Randomizer $rng): array
    {
        $start = CarbonImmutable::parse(self::CANDIDATE_START);

        if ($rng->getInt(0, 3) === 0) {
            $period = $rng->getInt(0, 1) === 0 ? LeavePeriod::AM : LeavePeriod::PM;

            return [$period, $start->toDateString(), $start->toDateString(), 0.5];
        }

        $length = $rng->getInt(1, 5);

        return [LeavePeriod::Full, $start->toDateString(), $start->addDays($length - 1)->toDateString(), (float) $length];
    }
}
