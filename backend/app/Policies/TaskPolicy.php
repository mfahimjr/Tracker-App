<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    private function isManager(User $user): bool
    {
        return $user->hasAnyRole(['CEO', 'Admin']);
    }

    public function view(User $user, Task $task): bool
    {
        return $user->can('view', $task->project);
    }

    /** Used for creating a task under a project: `can('create', [Task::class, $project])`. */
    public function create(User $user, Project $project): bool
    {
        return $user->can('view', $project);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->isManager($user) || $task->owner_id === $user->id;
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->isManager($user);
    }
}
