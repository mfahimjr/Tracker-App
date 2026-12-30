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

class LeaveCalendarMaskingPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-leave, Property 16: Calendar and roster show the role-visible set with Medical masked
     *
     * For random leave sets and a random viewer, the leave calendar returns exactly the overlapping
     * Approved requests for Staff and Approved plus Pending for Managers, with no reason, notes or
     * attachment. Medical shows as "Away" unless the viewer is the Applicant or a Manager. The roster
     * and the leave events of the dashboard calendar follow the same masking.
     *
     * Validates: Requirements 9.1, 9.3, 9.9, 11.4, 11.5, 11.8
     */
    public function test_calendar_and_roster_show_visible_set_with_medical_masked(): void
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

                $count = $rng->getInt(0, 25);
                for ($n = 0; $n < $count; $n++) {
                    $start = $base->addDays($rng->getInt(0, 40));
                    $period = $periods[$rng->getInt(0, count($periods) - 1)];
                    $span = $period === LeavePeriod::Full ? $rng->getInt(0, 4) : 0;
                    LeaveRequest::factory()->create([
                        'user_id' => $users[$rng->getInt(0, count($users) - 1)]->id,
                        'status' => $statuses[$rng->getInt(0, count($statuses) - 1)],
                        'type' => $types[$rng->getInt(0, count($types) - 1)],
                        'period' => $period,
                        'start_date' => $start->toDateString(),
                        'end_date' => $start->addDays($span)->toDateString(),
                    ]);
                }

                $viewer = $users[$rng->getInt(0, count($users) - 1)];
                $isManager = $viewer->hasAnyRole(['CEO', 'Admin']);
                $from = $base->addDays($rng->getInt(0, 40));
                $to = $from->addDays($rng->getInt(0, 30));
                $fromStr = $from->toDateString();
                $toStr = $to->toDateString();
                $visibleStatuses = $isManager
                    ? [LeaveStatus::Approved, LeaveStatus::Pending]
                    : [LeaveStatus::Approved];

                $overlapping = LeaveRequest::query()->with('user')->get()
                    ->filter(fn ($l) => $l->start_date->toDateString() <= $toStr && $l->end_date->toDateString() >= $fromStr);
                $expected = $overlapping->filter(fn ($l) => in_array($l->status, $visibleStatuses, true));
                $label = fn (LeaveRequest $l): string => $l->type === LeaveType::Medical && ! $isManager && $l->user_id !== $viewer->id
                    ? 'Away'
                    : $l->type->value;

                // Leave calendar.
                $response = $this->actingAs($viewer)
                    ->getJson("/api/v1/leaves/calendar?from=$fromStr&to=$toStr")->assertOk();
                $items = collect($response->json('data'));
                $this->assertSame(
                    $expected->pluck('id')->sort()->values()->all(),
                    $items->pluck('id')->sort()->values()->all(),
                    'calendar ids equal the role-visible set'
                );
                foreach ($items as $item) {
                    $leave = $expected->firstWhere('id', $item['id']);
                    $this->assertSame($label($leave), $item['type'], 'calendar type masking');
                    foreach (['reason', 'notes', 'note', 'attachment', 'attachments'] as $key) {
                        $this->assertArrayNotHasKey($key, $item);
                    }
                }

                // Roster on a random day.
                $day = $from->addDays($rng->getInt(0, 10))->toDateString();
                $rosterExpected = LeaveRequest::query()->get()
                    ->filter(fn ($l) => $l->start_date->toDateString() <= $day && $l->end_date->toDateString() >= $day
                        && in_array($l->status, $visibleStatuses, true));
                $roster = collect($this->actingAs($viewer)->getJson("/api/v1/leaves/roster?date=$day")->assertOk()->json('data'));
                $this->assertSame(
                    $rosterExpected->pluck('id')->sort()->values()->all(),
                    $roster->pluck('id')->sort()->values()->all(),
                    'roster ids equal the role-visible set'
                );
                foreach ($roster as $item) {
                    $leave = $rosterExpected->firstWhere('id', $item['id']);
                    $this->assertSame($label($leave), $item['type'], 'roster type masking');
                    foreach (['reason', 'notes', 'note', 'attachment', 'attachments'] as $key) {
                        $this->assertArrayNotHasKey($key, $item);
                    }
                }

                // Dashboard calendar leave events: Approved only, weekdays, same masking.
                $events = collect($this->actingAs($viewer)->getJson("/api/v1/calendar?from=$fromStr&to=$toStr")->assertOk()->json('data'))
                    ->where('type', 'leave');
                $approved = $overlapping->filter(fn ($l) => $l->status === LeaveStatus::Approved);
                $expectedEvents = [];
                foreach ($approved as $l) {
                    $d = CarbonImmutable::parse(max($fromStr, $l->start_date->toDateString()));
                    $last = min($toStr, $l->end_date->toDateString());
                    for (; $d->toDateString() <= $last; $d = $d->addDay()) {
                        if (! $d->isWeekend()) {
                            $expectedEvents['leave-'.$l->id.'-'.$d->toDateString()] = $l;
                        }
                    }
                }
                $this->assertEqualsCanonicalizing(array_keys($expectedEvents), $events->pluck('id')->all(), 'event ids');
                foreach ($events as $event) {
                    $l = $expectedEvents[$event['id']];
                    $this->assertStringContainsString(' · '.$label($l), $event['title'], 'event masking');
                    if ($label($l) === 'Away') {
                        $this->assertStringNotContainsString('Medical', $event['title']);
                    }
                    foreach (['reason', 'notes', 'note', 'attachment', 'attachments'] as $key) {
                        $this->assertArrayNotHasKey($key, $event);
                    }
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 16 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
