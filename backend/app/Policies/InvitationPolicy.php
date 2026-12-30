<?php

namespace App\Policies;

use App\Models\Invitation;
use App\Models\User;

// Spec 23: CEO and Admin invite, resend and revoke. Staff cannot.
class InvitationPolicy
{
    public function manage(User $user): bool
    {
        return $user->hasAnyRole(['CEO', 'Admin']);
    }

    public function viewAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, Invitation $invitation): bool
    {
        return $this->manage($user);
    }
}
