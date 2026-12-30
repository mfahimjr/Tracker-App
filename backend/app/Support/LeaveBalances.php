<?php

namespace App\Support;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\User;

/** Entitled, used (Approved), pending and remaining days per leave type for one year. */
class LeaveBalances
{
    /**
     * @return list<array{type: string, entitled: float|null, used: float, pending: float, remaining: float|null}>
     */
    public static function for(User $user, int $year, ?int $exceptLeaveId = null): array
    {
        $entitled = LeaveEntitlement::query()->where('user_id', $user->id)->where('year', $year)
            ->get()->mapWithKeys(fn (LeaveEntitlement $e) => [$e->type->value => (float) $e->days]);

        $taken = LeaveRequest::query()
            ->where('user_id', $user->id)
            ->whereYear('start_date', $year)
            ->active()
            ->when($exceptLeaveId, fn ($q) => $q->whereKeyNot($exceptLeaveId))
            ->get(['type', 'status', 'days']);

        return array_map(function (LeaveType $type) use ($entitled, $taken) {
            $ofType = $taken->filter(fn (LeaveRequest $l) => $l->type === $type);
            $used = (float) $ofType->where('status', LeaveStatus::Approved)->sum('days');
            $pending = (float) $ofType->where('status', LeaveStatus::Pending)->sum('days');
            $cap = $entitled[$type->value] ?? LeaveEntitlement::DEFAULTS[$type->value] ?? null;

            return [
                'type' => $type->value,
                'entitled' => $cap,
                'used' => $used,
                'pending' => $pending,
                'remaining' => $cap === null ? null : round($cap - $used - $pending, 1),
            ];
        }, LeaveType::cases());
    }
}
