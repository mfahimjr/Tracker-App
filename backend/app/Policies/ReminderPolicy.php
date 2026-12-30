<?php

namespace App\Policies;

use App\Models\Reminder;
use App\Models\User;

// Master prompt section 18. Decided 8 December 2026: everyone may remind colleagues, as in
// the original app. Only the creator edits or deletes; only creator and recipient see one.
class ReminderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Reminder $reminder): bool
    {
        return $reminder->creator_id === $user->id || $reminder->recipient_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** Ability "set Reminders for other users". Active users only, which the request already checks. */
    public function remindOthers(User $user): bool
    {
        return $user->is_active !== false;
    }

    public function update(User $user, Reminder $reminder): bool
    {
        return $reminder->creator_id === $user->id;
    }

    public function delete(User $user, Reminder $reminder): bool
    {
        return $reminder->creator_id === $user->id;
    }
}
