<?php

namespace App\Events;

use App\Models\LeaveApproval;
use App\Models\LeaveRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Raised after an approve, reject, cancel or clarification request commits
 * (spec 13.2). The action is read from the history entry's `action`.
 */
class LeaveDecided
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly LeaveRequest $leave,
        public readonly LeaveApproval $historyEntry,
    ) {}
}
