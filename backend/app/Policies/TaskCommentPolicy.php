<?php

namespace App\Policies;

use App\Models\TaskComment;
use App\Models\User;

// tracker-2-phase2-extras, requirement 5.7. Access to the task itself is checked by TaskPolicy::comment.
class TaskCommentPolicy
{
    public function update(User $user, TaskComment $comment): bool
    {
        return $comment->user_id !== null && $comment->user_id === $user->id;
    }

    public function delete(User $user, TaskComment $comment): bool
    {
        return $this->update($user, $comment) || $user->hasAnyRole(['CEO', 'Admin']);
    }
}
