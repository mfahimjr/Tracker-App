<?php

namespace Tests\Feature;

use App\Enums\LeaveStatus;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\Contact;
use App\Models\LeaveRequest;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Database\Seeders\OperationsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationsSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday 15:00 in Kuala Lumpur.
        Carbon::setTestNow('2026-06-17 07:00:00');
        CarbonImmutable::setTestNow('2026-06-17 07:00:00');
        $this->seed(RoleSeeder::class);
        $this->seed(DemoSeeder::class);
        $this->seed(OperationsSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_seeds_the_expected_volumes(): void
    {
        $this->assertSame(60, LeaveRequest::count());
        $this->assertSame(25, Announcement::count());
        $this->assertSame(45, Contact::where('group', '!=', 'Staff')->count());
        $this->assertEqualsWithDelta(700, AttendanceRecord::count(), 60);
    }

    public function test_records_are_internally_consistent(): void
    {
        $this->assertSame(0, AttendanceRecord::whereColumn('clock_out_at', '<', 'clock_in_at')->count());
        $this->assertSame(0, AttendanceRecord::where('clock_in_at', '>', now())->count());
        $this->assertSame(0, LeaveRequest::whereColumn('end_date', '<', 'start_date')->count());
        $this->assertSame(0, Announcement::where('created_at', '>', now())->count());

        // Nobody has overlapping open leave.
        $open = LeaveRequest::whereIn('status', [LeaveStatus::Pending->value, LeaveStatus::Approved->value])->get();
        foreach ($open->groupBy('user_id') as $rows) {
            $days = $rows->flatMap(fn (LeaveRequest $l) => collect(range(0, $l->start_date->diffInDays($l->end_date)))
                ->map(fn ($n) => $l->start_date->copy()->addDays($n)->toDateString()));
            $this->assertSame($days->count(), $days->unique()->count());
        }
    }

    public function test_contacts_are_fictional(): void
    {
        $this->assertSame(0, Contact::whereNotNull('email')->where('email', 'not like', '%@example.com')->count());
        $this->assertSame(0, Contact::where('phone', 'not like', '+60 00-000 %')->count());
    }

    public function test_running_twice_does_not_duplicate(): void
    {
        $this->seed(OperationsSeeder::class);

        $this->assertSame(60, LeaveRequest::count());
    }
}
