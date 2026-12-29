<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    /** CEO and Admin manage every project (spec 9.3). */
    private function isManager(User $user): bool
    {
        return $user->hasAnyRole(['CEO', 'Admin']);
    }

    public function viewAny(User $user): bool
    {
        // The list itself is scoped by Project::visibleTo().
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        if ($this->isManager($user)) {
            return true;
        }

        return $project->owner_id === $user->id
            || $project->members()->whereKey($user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $this->isManager($user);
    }

    public function update(User $user, Project $project): bool
    {
        return $this->isManager($user);
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->isManager($user);
    }

    /** The project owner and Managers add or remove members (tracker-2-phase2-extras, 3.6). */
    public function manageMembers(User $user, Project $project): bool
    {
        return $this->isManager($user) || $project->owner_id === $user->id;
    }

    public function updateStage(User $user, Project $project): bool
    {
        return $this->isManager($user);
    }
}
