<?php

namespace App\Events;

use App\Models\LeaveApproval;
use App\Models\LeaveRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Raised after a leave request's submission commits (spec 13.1).
 *
 * Deviates from the design's `LeaveSubmitted(LeaveRequest $leave)` by also
 * carrying the Submitted history entry, so listeners can build the
 * (leave, action, history id) idempotency key required by spec 13.5.
 */
class LeaveSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly LeaveRequest $leave,
        public readonly LeaveApproval $historyEntry,
    ) {}
}
