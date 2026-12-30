<?php

namespace Tests\Feature\Properties;

use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveEntitlementUpdatePropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    private const YEAR = 2030;

    /**
     * Feature: tracker-2-leave, Property 13: Entitlement updates are rejected below committed usage and validated in range
     *
     * For any user, Leave_Type (not Unpaid), year, and arbitrary used+pending total, a PUT
     * /v1/leave-entitlements request succeeds if and only if days is a multiple of 0.5 between 0 and
     * 365 inclusive and is not less than the used-plus-pending total. Otherwise it is rejected with 422.
     * Unpaid is always rejected.
     *
     * Validates: Requirements 8.5, 8.7, 8.9, 8.10
     */
    public function test_entitlement_update_is_validated_against_range_step_and_committed_usage(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        // The route allows 30 writes a minute; the property needs 200 requests.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seed(RoleSeeder::class);
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('CEO');

        $types = [LeaveType::Annual, LeaveType::Medical, LeaveType::Replacement];
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $employee = User::factory()->create(['is_active' => true]);
                $employee->assignRole('Staff');

                $type = $types[$rng->getInt(0, count($types) - 1)];

                if ($rng->getInt(0, 1) === 1) {
                    LeaveEntitlement::create([
                        'user_id' => $employee->id,
                        'year' => self::YEAR,
                        'type' => $type,
                        'days' => $rng->getInt(0, 40) / 2,
                    ]);
                }

                $committed = 0.0;
                foreach (range(0, $rng->getInt(0, 3)) as $n) {
                    $days = $rng->getInt(1, 10) / 2;
                    $status = [LeaveStatus::Pending, LeaveStatus::Approved, LeaveStatus::Rejected, LeaveStatus::Cancelled][$rng->getInt(0, 3)];
                    $date = sprintf('%d-%02d-%02d', self::YEAR, $n + 1, 5);
                    LeaveRequest::factory()->create([
                        'user_id' => $employee->id,
                        'type' => $type,
                        'period' => LeavePeriod::Full,
                        'start_date' => $date,
                        'end_date' => $date,
                        'days' => $days,
                        'status' => $status,
                    ]);
                    if (in_array($status, [LeaveStatus::Pending, LeaveStatus::Approved], true)) {
                        $committed += $days;
                    }
                }

                $days = $this->randomDays($rng, $committed);
                $valid = $days >= 0 && $days <= 365 && fmod($days * 2, 1.0) === 0.0 && $days >= $committed;

                $response = $this->actingAs($manager)->putJson('/api/v1/leave-entitlements', [
                    'user_id' => $employee->id,
                    'year' => self::YEAR,
                    'type' => $type->value,
                    'days' => $days,
                ]);

                if ($valid) {
                    // 201 when the row is created, 200 when an existing row is updated.
                    $this->assertContains($response->getStatusCode(), [200, 201]);
                    $this->assertEquals($days, (float) LeaveEntitlement::where([
                        'user_id' => $employee->id, 'year' => self::YEAR, 'type' => $type->value,
                    ])->value('days'));
                } else {
                    $response->assertUnprocessable()->assertJsonValidationErrors('days');
                }

                // Unpaid has no Entitlement (8.10), whatever the days.
                $this->actingAs($manager)->putJson('/api/v1/leave-entitlements', [
                    'user_id' => $employee->id,
                    'year' => self::YEAR,
                    'type' => LeaveType::Unpaid->value,
                    'days' => $rng->getInt(0, 40) / 2,
                ])->assertUnprocessable()->assertJsonValidationErrors('type');
            }
        } catch (Throwable $e) {
            $this->fail("Property 13 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /** Mix of valid, off-step, out-of-range and boundary values, many clustered around the committed total. */
    private function randomDays(Randomizer $rng, float $committed): float
    {
        return match ($rng->getInt(0, 6)) {
            0 => $rng->getInt(0, 730) / 2,
            1 => $committed,
            2 => max(0.0, $committed - $rng->getInt(1, 6) / 2),
            3 => $committed + $rng->getInt(1, 6) / 2,
            4 => $rng->getInt(0, 1460) / 4,
            5 => [-0.5, -1.0, 365.0, 365.5, 366.0, 400.0, 0.0][$rng->getInt(0, 6)],
            default => $committed + $rng->getInt(0, 10) / 4,
        };
    }
}
