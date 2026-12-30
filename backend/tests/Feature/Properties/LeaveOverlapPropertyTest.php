<?php

namespace Tests\Feature\Properties;

use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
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

class LeaveOverlapPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    private const NOW = '2030-03-04 02:00:00';

    /** Monday, after NOW. Candidate and existing ranges start on a weekday within the next two weeks. */
    private const WINDOW_START = '2030-03-11';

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
     * Feature: tracker-2-leave, Property 4: Own-overlap rejection respects the AM/PM exception
     *
     * For an Applicant with a random set of existing requests (any status) and a random candidate,
     * the candidate is rejected with 422 on `from` if and only if it shares a calendar day with an
     * existing Pending or Approved request of that Applicant, unless both are on the same single
     * day with one AM and the other PM. Unpaid leave is used so the Balance rule does not interfere.
     *
     * Validates: Requirements 2.11
     */
    public function test_own_overlap_is_rejected_except_for_am_and_pm_on_the_same_day(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        // Spec 12.6 allows 30 writes a minute; the property needs more than that.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seed(RoleSeeder::class);
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $user = User::factory()->create(['is_active' => true]);
                $user->assignRole('Staff');

                $existing = [];
                foreach (range(1, $rng->getInt(0, 4)) as $n) {
                    if ($rng->getInt(0, 4) === 0 && $n > 1) {
                        continue;
                    }
                    $range = $this->randomRange($rng);
                    $status = [LeaveStatus::Pending, LeaveStatus::Approved, LeaveStatus::Rejected, LeaveStatus::Cancelled][$rng->getInt(0, 3)];
                    LeaveRequest::factory()->create([
                        'user_id' => $user->id,
                        'type' => LeaveType::Unpaid,
                        'period' => $range['period'],
                        'start_date' => $range['from'],
                        'end_date' => $range['to'],
                        'days' => $range['period'] === LeavePeriod::Full ? 1 : 0.5,
                        'status' => $status,
                    ]);
                    $existing[] = $range + ['holding' => in_array($status, [LeaveStatus::Pending, LeaveStatus::Approved], true)];
                }

                $candidate = $this->randomRange($rng);

                $expectedClash = false;
                foreach ($existing as $row) {
                    if (! $row['holding'] || $row['from'] > $candidate['to'] || $row['to'] < $candidate['from']) {
                        continue;
                    }
                    $halfDayPair = $candidate['period'] !== LeavePeriod::Full
                        && $row['period'] !== LeavePeriod::Full
                        && $candidate['period'] !== $row['period'];
                    if (! $halfDayPair) {
                        $expectedClash = true;
                    }
                }

                $response = $this->actingAs($user)->postJson('/api/v1/leaves', [
                    'type' => 'Unpaid',
                    'period' => $candidate['period']->value,
                    'from' => $candidate['from'],
                    'to' => $candidate['to'],
                ]);

                if ($expectedClash) {
                    $response->assertUnprocessable()->assertJsonValidationErrors('from');
                } else {
                    $response->assertCreated();
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 4 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * A weekday start within two weeks. AM and PM are only generated for single days.
     *
     * @return array{period: LeavePeriod, from: string, to: string}
     */
    private function randomRange(Randomizer $rng): array
    {
        $start = CarbonImmutable::parse(self::WINDOW_START)->addDays($rng->getInt(0, 4) + 7 * $rng->getInt(0, 1));
        $single = $rng->getInt(0, 1) === 0;
        $period = $single ? [LeavePeriod::Full, LeavePeriod::AM, LeavePeriod::PM][$rng->getInt(0, 2)] : LeavePeriod::Full;
        $end = $single ? $start : $start->addDays($rng->getInt(1, 4));

        return ['period' => $period, 'from' => $start->toDateString(), 'to' => $end->toDateString()];
    }
}
