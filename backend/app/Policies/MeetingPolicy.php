<?php

namespace App\Policies;

use App\Models\Meeting;
use App\Models\User;

// tracker-2-phase4-ai, requirement 8.2. Read: creator, attendees who are users, Managers. Write: creator, Managers.
class MeetingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Meeting $meeting): bool
    {
        return $this->manages($user, $meeting)
            || $meeting->attendees()->where('user_id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->is_active !== false;
    }

    public function update(User $user, Meeting $meeting): bool
    {
        return $this->manages($user, $meeting);
    }

    public function delete(User $user, Meeting $meeting): bool
    {
        return $this->manages($user, $meeting);
    }

    private function manages(User $user, Meeting $meeting): bool
    {
        return $meeting->created_by === $user->id || $user->hasAnyRole(['CEO', 'Admin']);
    }
}
