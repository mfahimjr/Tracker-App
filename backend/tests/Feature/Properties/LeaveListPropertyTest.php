<?php

namespace Tests\Feature\Properties;

use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveListPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-leave, Property 11: List visibility and filters are role- and parameter-correct
     *
     * For random leave sets across several applicants and a random requester, the list holds
     * exactly the requester's own requests for Staff and all requests for CEO/Admin. With random
     * status, type, period, applicant and date-range filters, the returned ids equal the expected
     * filtered set. A random per_page returns min(per_page, matches) items, and 25 when omitted.
     *
     * Validates: Requirements 7.1, 7.2, 7.3, 7.4, 7.5, 14.9
     */
    public function test_list_visibility_filters_and_page_size(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        $this->seed(RoleSeeder::class);
        $users = [
            $this->userWithRole('Staff'),
            $this->userWithRole('Staff'),
            $this->userWithRole('Staff'),
            $this->userWithRole('Admin'),
            $this->userWithRole('CEO'),
        ];
        $statuses = LeaveStatus::cases();
        $types = LeaveType::cases();
        $periods = LeavePeriod::cases();
        $base = CarbonImmutable::parse('2030-01-01');
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                LeaveRequest::query()->delete();

                $count = $rng->getInt(0, 40);
                for ($n = 0; $n < $count; $n++) {
                    $start = $base->addDays($rng->getInt(0, 60));
                    LeaveRequest::factory()->create([
                        'user_id' => $users[$rng->getInt(0, count($users) - 1)]->id,
                        'status' => $statuses[$rng->getInt(0, count($statuses) - 1)],
                        'type' => $types[$rng->getInt(0, count($types) - 1)],
                        'period' => $periods[$rng->getInt(0, count($periods) - 1)],
                        'start_date' => $start->toDateString(),
                        'end_date' => $start->addDays($rng->getInt(0, 4))->toDateString(),
                    ]);
                }

                $requester = $users[$rng->getInt(0, count($users) - 1)];
                $isManager = $requester->hasAnyRole(['CEO', 'Admin']);
                $params = [];
                $expected = LeaveRequest::query()->get()
                    ->when(! $isManager, fn ($c) => $c->where('user_id', $requester->id));

                if ($rng->getInt(0, 1)) {
                    $status = $statuses[$rng->getInt(0, count($statuses) - 1)];
                    $params['status'] = $status->value;
                    $expected = $expected->filter(fn ($l) => $l->status === $status);
                }
                if ($rng->getInt(0, 1)) {
                    $type = $types[$rng->getInt(0, count($types) - 1)];
                    $params['type'] = $type->value;
                    $expected = $expected->filter(fn ($l) => $l->type === $type);
                }
                if ($rng->getInt(0, 1)) {
                    $period = $periods[$rng->getInt(0, count($periods) - 1)];
                    $params['period'] = $period->value;
                    $expected = $expected->filter(fn ($l) => $l->period === $period);
                }
                if ($rng->getInt(0, 1)) {
                    $applicant = $users[$rng->getInt(0, count($users) - 1)];
                    $params['user_id'] = $applicant->id;
                    $expected = $expected->filter(fn ($l) => $l->user_id === $applicant->id);
                }
                if ($rng->getInt(0, 1)) {
                    $from = $base->addDays($rng->getInt(0, 60));
                    $to = $from->addDays($rng->getInt(0, 20));
                    $params['from'] = $from->toDateString();
                    $params['to'] = $to->toDateString();
                    $expected = $expected->filter(fn ($l) => $l->start_date->toDateString() <= $params['to']
                        && $l->end_date->toDateString() >= $params['from']);
                }

                $expectedIds = $expected->pluck('id')->sort()->values()->all();
                $total = count($expectedIds);

                // Visibility and filters, with the page large enough to hold every match.
                $params['per_page'] = 100;
                $response = $this->actingAs($requester)->getJson('/api/v1/leaves?'.http_build_query($params))->assertOk();
                $ids = collect($response->json('data'))->pluck('id')->sort()->values()->all();
                $this->assertSame($expectedIds, $ids, 'returned ids equal expected set');
                if (! $isManager) {
                    foreach ($response->json('data') as $item) {
                        $this->assertSame($requester->id, $item['employee']['id'], 'staff sees only own');
                    }
                }

                // Page size.
                $perPage = $rng->getInt(1, 100);
                $params['per_page'] = $perPage;
                $this->actingAs($requester)->getJson('/api/v1/leaves?'.http_build_query($params))
                    ->assertOk()->assertJsonCount(min($perPage, $total), 'data');

                // Default page size.
                unset($params['per_page']);
                $this->actingAs($requester)->getJson('/api/v1/leaves?'.http_build_query($params))
                    ->assertOk()->assertJsonCount(min(25, $total), 'data');
            }
        } catch (Throwable $e) {
            $this->fail("Property 11 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
