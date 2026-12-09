<?php

namespace App\Policies;

use App\Models\User;

/**
 * Master prompt section 12: finance is CEO and Admin only, enforced on the server.
 * Registered for Invoice and Transaction, so every ability maps to the same rule.
 */
class FinancePolicy
{
    private function isManager(User $user): bool
    {
        return $user->hasAnyRole(['CEO', 'Admin']);
    }

    public function viewAny(User $user): bool
    {
        return $this->isManager($user);
    }

    public function view(User $user): bool
    {
        return $this->isManager($user);
    }

    public function create(User $user): bool
    {
        return $this->isManager($user);
    }

    public function update(User $user): bool
    {
        return $this->isManager($user);
    }

    public function delete(User $user): bool
    {
        return $this->isManager($user);
    }
}
