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

    /** Reading or writing subtasks and comments: Managers, the item owner and anyone who may see the project (5.6). */
    public function viewDetails(User $user, Task $task): bool
    {
        return $this->isManager($user) || $task->owner_id === $user->id || $user->can('view', $task->project);
    }

    public function comment(User $user, Task $task): bool
    {
        return $this->viewDetails($user, $task);
    }

    public function manageSubtasks(User $user, Task $task): bool
    {
        return $this->viewDetails($user, $task);
    }

    /** The description is editable by the item owner, the project owner and Managers (5.2). */
    public function editDescription(User $user, Task $task): bool
    {
        return $this->isManager($user) || $task->owner_id === $user->id || $task->project->owner_id === $user->id;
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->isManager($user);
    }
}
