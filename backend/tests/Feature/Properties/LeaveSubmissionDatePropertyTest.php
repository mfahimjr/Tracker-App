<?php

namespace Tests\Feature\Properties;

use App\Enums\LeavePeriod;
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

class LeaveSubmissionDatePropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-leave, Property 3: Submission date validity is accept/reject symmetric with the stated rules
     *
     * For random start date, end date and period (including invalid combinations), submission is
     * accepted if and only if end is not before start, both dates share a calendar year, the period
     * is Full or the range is a single day, and the computed days are above zero. Otherwise the
     * response is 422 with a field-level error on the relevant field and no request is stored.
     * Each iteration uses a fresh applicant so balance and overlap never decide the outcome.
     *
     * Validates: Requirements 2.6, 2.7, 2.8, 2.14
     */
    public function test_submission_is_accepted_if_and_only_if_dates_satisfy_the_rules(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        // Spec 12.6 allows 30 writes a minute; the property needs more than that.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seed(RoleSeeder::class);
        $periods = LeavePeriod::cases();
        $accepted = 0;
        $rejected = 0;
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $applicant = User::factory()->create(['is_active' => true]);
                $applicant->assignRole('Staff');

                $period = $periods[$rng->getInt(0, count($periods) - 1)];
                $start = $this->randomStart($rng);
                $end = $this->randomEnd($rng, $start, $period);

                $endBeforeStart = $end->lessThan($start);
                $crossYear = $start->year !== $end->year;
                $multiDayHalf = $period !== LeavePeriod::Full && $start->toDateString() !== $end->toDateString();
                $days = $endBeforeStart || $crossYear || $multiDayHalf
                    ? null
                    : LeaveDays::count($start, $end, $period);
                $valid = $days !== null && $days > 0;

                $response = $this->actingAs($applicant)->postJson('/api/v1/leaves', [
                    'type' => LeaveType::Annual->value,
                    'period' => $period->value,
                    'from' => $start->toDateString(),
                    'to' => $end->toDateString(),
                    'reason' => 'Property 3',
                ]);

                $context = "{$start->toDateString()} to {$end->toDateString()} {$period->value}";

                if ($valid) {
                    $accepted++;
                    $this->assertContains($response->getStatusCode(), [200, 201], "valid dates accepted ($context)");
                    $this->assertSame(1, LeaveRequest::query()->where('user_id', $applicant->id)->count(), "stored ($context)");

                    continue;
                }

                $rejected++;
                $response->assertStatus(422);
                $expectedField = $days === null ? 'to' : 'from';
                $response->assertJsonValidationErrors([$expectedField]);
                $this->assertSame(0, LeaveRequest::query()->where('user_id', $applicant->id)->count(), "nothing stored ($context)");
            }

            $this->assertGreaterThan(0, $accepted, 'generator produced accepted cases');
            $this->assertGreaterThan(0, $rejected, 'generator produced rejected cases');
        } catch (Throwable $e) {
            $this->fail("Property 3 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /** Starts in 2030, mostly mid-year, sometimes in the last days of December to reach year boundaries. */
    private function randomStart(Randomizer $rng): CarbonImmutable
    {
        if ($rng->getInt(0, 4) === 0) {
            return CarbonImmutable::parse('2030-12-25')->addDays($rng->getInt(0, 6));
        }

        return CarbonImmutable::parse('2030-03-01')->addDays($rng->getInt(0, 60));
    }

    /** Mixes valid ends with before-start, multi-day and year-crossing ends. */
    private function randomEnd(Randomizer $rng, CarbonImmutable $start, LeavePeriod $period): CarbonImmutable
    {
        return match ($rng->getInt(0, 3)) {
            0 => $start,
            1 => $start->subDays($rng->getInt(1, 10)),
            2 => $start->addDays($rng->getInt(1, 5)),
            // Up to 18 days holds at most 14 working days, within the Annual balance.
            default => $start->addDays($rng->getInt(0, 17)),
        };
    }
}
