<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

// Master prompt section 10: Staff see their own history, CEO and Admin see the team.
class AttendanceRecordPolicy
{
    private function isManager(User $user): bool
    {
        return $user->hasAnyRole(['CEO', 'Admin']);
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, AttendanceRecord $record): bool
    {
        return $this->isManager($user) || $record->user_id === $user->id;
    }

    public function review(User $user, AttendanceRecord $record): bool
    {
        return $this->isManager($user);
    }
}
