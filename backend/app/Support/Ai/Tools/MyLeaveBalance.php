<?php

namespace App\Support\Ai\Tools;

use App\Models\User;
use App\Support\LeaveBalances;
use Carbon\CarbonImmutable;
use stdClass;

class MyLeaveBalance implements AiTool
{
    public function name(): string
    {
        return 'my_leave_balance';
    }

    public function description(): string
    {
        return "The user's own leave balance for this year by leave type: entitled, used, pending and remaining days.";
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => new stdClass, 'additionalProperties' => false];
    }

    public function managersOnly(): bool
    {
        return false;
    }

    public function run(User $user, array $input): array
    {
        $year = CarbonImmutable::now(config('app.display_timezone'))->year;
        $rows = LeaveBalances::for($user, $year);

        return [
            'summary' => "Your leave balance for {$year}:",
            'items' => array_map(fn (array $r) => $r + [
                'label' => $r['type'].': '.($r['remaining'] === null ? 'no limit' : $r['remaining'].' days left')
                    .' (used '.$r['used'].($r['pending'] > 0 ? ', pending '.$r['pending'] : '').')',
            ], $rows),
        ];
    }
}
