<?php

namespace App\Listeners;

use App\Events\LeaveSubmitted;
use App\Models\User;
use App\Notifications\LeaveNotification;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Notifies every active Manager other than the Applicant of a new leave
 * request (spec 13.3). Database channel only, no mail (spec 13.7).
 */
class NotifyManagersOfSubmission implements ShouldQueue
{
    public function handle(LeaveSubmitted $event): void
    {
        $leave = $event->leave;
        $entry = $event->historyEntry;

        $managers = User::role(['CEO', 'Admin'], 'web')
            ->where('is_active', true)
            ->whereKeyNot($leave->user_id)
            ->get();

        foreach ($managers as $manager) {
            if (LeaveNotification::existsFor($manager, $entry->action, $entry->id)) {
                continue;
            }

            // notifyNow: this listener is already queued, so writing inline keeps
            // the existence check and the insert in the same job (spec 13.5).
            $manager->notifyNow(new LeaveNotification($leave->id, $entry->action, $entry->id));
        }
    }
}
