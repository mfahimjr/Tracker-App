<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;

// Master prompt section 11. Everyone could add and edit contacts in the original Tracker,
// so that stays. Permanent delete is limited to managers and the person who added it.
class ContactPolicy
{
    private function isManager(User $user): bool
    {
        return $user->hasAnyRole(['CEO', 'Admin']);
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Contact $contact): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Contact $contact): bool
    {
        return true;
    }

    /** Upload or remove the photo: Managers and the person who added the contact (requirement 7.4). */
    public function managePhoto(User $user, Contact $contact): bool
    {
        return $this->isManager($user) || $contact->created_by === $user->id;
    }

    public function delete(User $user, Contact $contact): bool
    {
        return $this->isManager($user) || $contact->created_by === $user->id;
    }
}
