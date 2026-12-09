<?php

namespace App\Policies;

use App\Enums\AnnouncementStatus;
use App\Models\Announcement;
use App\Models\User;

// Master prompt section 7: anyone may submit, only CEO and Admin approve, reject or pin.
class AnnouncementPolicy
{
    private function isManager(User $user): bool
    {
        return $user->hasAnyRole(['CEO', 'Admin']);
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** Authors may edit or withdraw their own submission until it is decided. */
    public function update(User $user, Announcement $announcement): bool
    {
        return $this->isManager($user)
            || ($announcement->author_id === $user->id && $announcement->status === AnnouncementStatus::Pending);
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->update($user, $announcement);
    }

    public function moderate(User $user): bool
    {
        return $this->isManager($user);
    }
}
