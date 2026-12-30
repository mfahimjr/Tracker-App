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
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveBalanceRemainingPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    private const YEAR = 2030;

    /**
     * Feature: tracker-2-leave, Property 12: Balance remaining is always Entitlement minus used minus pending
     *
     * For any user, Leave_Type and year, with an arbitrary set of that user's Approved and Pending
     * Leave_Requests of that type and year and an arbitrary stored or Default_Entitlement, the
     * computed `remaining` equals `entitlement - used - pending` for capped types, and is null
     * (uncapped) for Unpaid.
     *
     * Validates: Requirements 8.1, 8.4, 8.11
     */
    public function test_balance_remaining_is_entitlement_minus_used_minus_pending(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);
        $statuses = LeaveStatus::cases();
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $user = User::factory()->create(['is_active' => true]);
                $user->assignRole('Staff');

                $expected = [];
                foreach (LeaveType::cases() as $type) {
                    $capped = $type !== LeaveType::Unpaid;
                    $entitled = $capped ? (float) LeaveEntitlement::DEFAULTS[$type->value] : null;
                    if ($capped && $rng->getInt(0, 1) === 1) {
                        $entitled = $rng->getInt(0, 60) / 2.0;
                        LeaveEntitlement::create([
                            'user_id' => $user->id,
                            'year' => self::YEAR,
                            'type' => $type,
                            'days' => $entitled,
                        ]);
                    }

                    $used = 0.0;
                    $pending = 0.0;
                    foreach (range(0, $rng->getInt(0, 5)) as $n) {
                        $status = $statuses[$rng->getInt(0, count($statuses) - 1)];
                        $days = $rng->getInt(1, 10) / 2;
                        // Roughly one request in five falls in another year and must not count.
                        $inYear = $rng->getInt(0, 4) !== 0;
                        $date = ($inYear ? self::YEAR : self::YEAR + 1).'-'.sprintf('%02d-%02d', $rng->getInt(1, 12), $rng->getInt(1, 28));

                        LeaveRequest::factory()->create([
                            'user_id' => $user->id,
                            'type' => $type,
                            'period' => LeavePeriod::Full,
                            'start_date' => $date,
                            'end_date' => $date,
                            'days' => $days,
                            'status' => $status,
                        ]);

                        if ($inYear && $status === LeaveStatus::Approved) {
                            $used += $days;
                        } elseif ($inYear && $status === LeaveStatus::Pending) {
                            $pending += $days;
                        }
                    }

                    $expected[$type->value] = [
                        'entitled' => $entitled,
                        'used' => $used,
                        'pending' => $pending,
                        'remaining' => $entitled === null ? null : $entitled - $used - $pending,
                    ];
                }

                $rows = collect($this->actingAs($user)
                    ->getJson('/api/v1/leaves/balances?year='.self::YEAR)
                    ->assertOk()
                    ->json('data'))->keyBy('type');

                foreach ($expected as $type => $want) {
                    $got = $rows[$type];
                    $this->assertSame($want['entitled'], $got['entitled'] === null ? null : (float) $got['entitled'], "$type entitled");
                    $this->assertEqualsWithDelta($want['used'], $got['used'], 0.001, "$type used");
                    $this->assertEqualsWithDelta($want['pending'], $got['pending'], 0.001, "$type pending");

                    if ($want['remaining'] === null) {
                        $this->assertNull($got['remaining'], "$type remaining");
                    } else {
                        $this->assertEqualsWithDelta($want['remaining'], $got['remaining'], 0.001, "$type remaining");
                    }
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 12 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }
}
