<?php

namespace App\Listeners;

use App\Enums\LeaveAction;
use App\Events\LeaveDecided;
use App\Models\User;
use App\Notifications\LeaveNotification;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Notifies the Applicant of an approval, rejection, clarification request or
 * a cancellation made by a Manager (spec 13.4). A self-cancel sends nothing.
 * Database channel only, no mail (spec 13.7).
 */
class NotifyApplicantOfDecision implements ShouldQueue
{
    public function handle(LeaveDecided $event): void
    {
        $leave = $event->leave;
        $entry = $event->historyEntry;
        $action = $entry->action;

        if (! in_array($action, [
            LeaveAction::Approved,
            LeaveAction::Rejected,
            LeaveAction::ClarificationRequested,
            LeaveAction::Cancelled,
        ], true)) {
            return;
        }

        if ($action === LeaveAction::Cancelled && ! $this->cancelledByManager($entry->actor_id, $leave->user_id)) {
            return;
        }

        $applicant = User::query()->find($leave->user_id);

        if ($applicant === null || LeaveNotification::existsFor($applicant, $action, $entry->id)) {
            return;
        }

        // notifyNow: this listener is already queued, so writing inline keeps
        // the existence check and the insert in the same job (spec 13.5).
        $applicant->notifyNow(new LeaveNotification($leave->id, $action, $entry->id));
    }

    private function cancelledByManager(?int $actorId, int $applicantId): bool
    {
        if ($actorId === null || $actorId === $applicantId) {
            return false;
        }

        return User::query()->find($actorId)?->hasAnyRole(['CEO', 'Admin']) ?? false;
    }
}
