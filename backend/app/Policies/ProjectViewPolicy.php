<?php

namespace App\Policies;

use App\Models\ProjectView;
use App\Models\User;

// Saved views are private to their owner (requirement 2.5).
class ProjectViewPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, ProjectView $view): bool
    {
        return $view->user_id === $user->id;
    }

    public function delete(User $user, ProjectView $view): bool
    {
        return $view->user_id === $user->id;
    }
}
