<?php

namespace Tests\Unit;

use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Support\LeaveConflicts;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class LeaveConflictsTest extends TestCase
{
    private function leave(int $id, int $user, string $start, string $end, LeaveStatus $status = LeaveStatus::Pending, ?int $relief = null): LeaveRequest
    {
        $leave = new LeaveRequest;
        $leave->forceFill([
            'id' => $id, 'user_id' => $user, 'start_date' => $start, 'end_date' => $end,
            'status' => $status, 'relief_user_id' => $relief,
        ]);

        return $leave;
    }

    public function test_availability_flags_days_above_threshold_and_skips_weekends(): void
    {
        $holding = collect([
            $this->leave(1, 1, '2025-03-07', '2025-03-10', LeaveStatus::Approved),
            $this->leave(2, 2, '2025-03-07', '2025-03-10'),
            $this->leave(3, 2, '2025-03-07', '2025-03-07'),
        ]);

        $days = LeaveConflicts::availability($holding, CarbonImmutable::parse('2025-03-07'), CarbonImmutable::parse('2025-03-10'), 5, 1);

        $this->assertSame(['active' => 5, 'approved' => 1, 'pending' => 1, 'conflict' => true], $days['2025-03-07']);
        $this->assertSame(['active' => 5, 'approved' => 0, 'pending' => 0, 'conflict' => false], $days['2025-03-08']);
    }

    public function test_overlaps_ignore_same_applicant_and_relief_conflict_uses_approved_only(): void
    {
        $target = $this->leave(1, 1, '2025-03-10', '2025-03-11', relief: 9);
        $holding = collect([
            $target,
            $this->leave(2, 1, '2025-03-10', '2025-03-10'),
            $this->leave(3, 2, '2025-03-11', '2025-03-12'),
        ]);

        $this->assertSame([3], LeaveConflicts::overlapsFor($target, $holding));
        $this->assertSame([['date' => '2025-03-11', 'requests' => [1, 3]]], LeaveConflicts::overlapGroups($holding, CarbonImmutable::parse('2025-03-10'), CarbonImmutable::parse('2025-03-12')));
        $this->assertTrue(LeaveConflicts::reliefConflict($target, collect([$this->leave(4, 9, '2025-03-11', '2025-03-11', LeaveStatus::Approved)])));
        $this->assertFalse(LeaveConflicts::reliefConflict($target, collect([$this->leave(5, 9, '2025-03-12', '2025-03-12', LeaveStatus::Approved)])));
    }
}
