<?php

namespace App\Support\Ai\Tools;

use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Approved leave on a day, as the shared roster shows it: names, type (Medical shows as "Away" to those who
 * may not see details) and period. Never the reason or the attachment (requirement 9.2).
 */
class TeamOnLeave implements AiTool
{
    public function name(): string
    {
        return 'team_on_leave';
    }

    public function description(): string
    {
        return 'Who is on approved leave on a date (default today, Malaysia time).';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => [
            'date' => ['type' => 'string', 'format' => 'date', 'description' => 'YYYY-MM-DD'],
        ], 'additionalProperties' => false];
    }

    public function managersOnly(): bool
    {
        return false;
    }

    public function run(User $user, array $input): array
    {
        $date = $input['date'] ?? CarbonImmutable::now(config('app.display_timezone'))->toDateString();
        $leaves = LeaveRequest::query()->with('user:id,name')->where('status', LeaveStatus::Approved->value)
            ->overlapping($date, $date)->orderBy('start_date')->limit(50)->get(['id', 'user_id', 'type', 'period', 'start_date', 'end_date']);

        return [
            'summary' => $leaves->isEmpty() ? "Nobody is on approved leave on {$date}." : "On leave on {$date}:",
            'items' => $leaves->map(fn (LeaveRequest $l) => [
                'name' => $l->user->name, 'type' => $l->typeLabelFor($user), 'period' => $l->period->value,
                'until' => $l->end_date->toDateString(),
                'label' => $l->user->name.' · '.$l->typeLabelFor($user).($l->period === LeavePeriod::Full ? '' : ' ('.$l->period->value.')').' · until '.$l->end_date->toDateString(),
            ])->all(),
        ];
    }
}
