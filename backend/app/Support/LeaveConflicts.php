<?php

namespace App\Support;

use App\Models\LeaveRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Staffing and overlap checks over in-memory leave requests (no database access).
 *
 * Weekends follow LeaveDays: they are not working days, so a request never occupies a
 * Saturday or Sunday. Those dates still appear in availability() with zero counts and no conflict.
 * A day is shared when two holding (Pending/Approved) requests of different applicants cover it,
 * regardless of AM/PM period.
 */
final class LeaveConflicts
{
    /**
     * @param  Collection<int, LeaveRequest>  $holdingRequests
     * @return array<string, array{active: int, approved: int, pending: int, conflict: bool}>
     */
    public static function availability(Collection $holdingRequests, CarbonImmutable $from, CarbonImmutable $to, int $activeStaffCount, int $threshold): array
    {
        $result = [];

        foreach (self::days($from, $to) as $day) {
            $key = $day->toDateString();
            $result[$key] = ['active' => $activeStaffCount, 'approved' => 0, 'pending' => 0, 'conflict' => false];

            if ($day->isWeekend()) {
                continue;
            }

            $approved = [];
            $pending = [];
            foreach ($holdingRequests as $request) {
                if (! self::covers($request, $day)) {
                    continue;
                }
                if ($request->status->value === 'Approved') {
                    $approved[$request->user_id] = true;
                } else {
                    $pending[$request->user_id] = true;
                }
            }

            $result[$key]['approved'] = count($approved);
            $result[$key]['pending'] = count($pending);
            $result[$key]['conflict'] = count($approved + $pending) > $threshold;
        }

        return $result;
    }

    /**
     * @param  Collection<int, LeaveRequest>  $holdingRequests
     * @return list<array{date: string, requests: list<int>}>
     */
    public static function overlapGroups(Collection $holdingRequests, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $groups = [];

        foreach (self::days($from, $to) as $day) {
            if ($day->isWeekend()) {
                continue;
            }

            $covering = $holdingRequests->filter(fn (LeaveRequest $r) => self::covers($r, $day));

            if ($covering->pluck('user_id')->unique()->count() < 2) {
                continue;
            }

            $groups[] = [
                'date' => $day->toDateString(),
                'requests' => $covering->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
            ];
        }

        return $groups;
    }

    /**
     * @param  Collection<int, LeaveRequest>  $holdingRequests
     * @return list<int>
     */
    public static function overlapsFor(LeaveRequest $target, Collection $holdingRequests): array
    {
        $days = self::workingDays($target);

        return $holdingRequests
            ->filter(fn (LeaveRequest $other) => $other->id !== $target->id
                && $other->user_id !== $target->user_id
                && collect($days)->contains(fn (CarbonImmutable $d) => self::covers($other, $d)))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, LeaveRequest>  $approvedRequests
     */
    public static function reliefConflict(LeaveRequest $target, Collection $approvedRequests): bool
    {
        if ($target->relief_user_id === null) {
            return false;
        }

        $days = self::workingDays($target);

        return $approvedRequests->contains(fn (LeaveRequest $r) => $r->user_id === $target->relief_user_id
            && collect($days)->contains(fn (CarbonImmutable $d) => self::covers($r, $d)));
    }

    /** @return list<CarbonImmutable> */
    private static function days(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [];
        for ($d = $from->startOfDay(); $d->lessThanOrEqualTo($to->startOfDay()); $d = $d->addDay()) {
            $days[] = $d;
        }

        return $days;
    }

    /** @return list<CarbonImmutable> */
    private static function workingDays(LeaveRequest $request): array
    {
        $from = CarbonImmutable::parse($request->start_date)->startOfDay();
        $to = CarbonImmutable::parse($request->end_date)->startOfDay();

        return array_values(array_filter(self::days($from, $to), fn (CarbonImmutable $d) => ! $d->isWeekend()));
    }

    private static function covers(LeaveRequest $request, CarbonImmutable $day): bool
    {
        return $day->greaterThanOrEqualTo(CarbonImmutable::parse($request->start_date)->startOfDay())
            && $day->lessThanOrEqualTo(CarbonImmutable::parse($request->end_date)->startOfDay());
    }
}
