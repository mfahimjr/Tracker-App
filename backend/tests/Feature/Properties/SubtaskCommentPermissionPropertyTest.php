<?php

namespace Tests\Feature\Properties;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SubtaskCommentPermissionPropertyTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    /**
     * Feature: tracker-2-phase2-extras, Property 4: Subtask and comment permissions
     *
     * Read and write succeed exactly when the user is a Manager, the item owner, or may see the project,
     * and comment edit and delete follow the author or Manager rule.
     *
     * Validates: Requirements 5.6, 5.7
     */
    public function test_access_matches_the_rule_for_random_users_and_items(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        mt_srand(20261211);
        $admin = $this->userWithRole('Admin');
        $staff = [];
        for ($i = 0; $i < 4; $i++) {
            $staff[] = $this->userWithRole('Staff');
        }
        $users = [$admin, ...$staff];

        for ($round = 0; $round < 8; $round++) {
            $project = Project::factory()->create(['owner_id' => $staff[mt_rand(0, 3)]->id]);
            $project->members()->attach(collect($staff)->random(mt_rand(0, 2))->pluck('id')->all());
            $task = Task::factory()->create(['project_id' => $project->id, 'owner_id' => $staff[mt_rand(0, 3)]->id]);
            $author = $users[mt_rand(0, 4)];
            $comment = TaskComment::create(['task_id' => $task->id, 'user_id' => $author->id, 'body' => 'c']);
            $memberIds = $project->members()->pluck('users.id')->push($project->owner_id)->all();

            foreach ($users as $user) {
                $mayAccess = $user->is($admin) || $task->owner_id === $user->id || in_array($user->id, $memberIds, true);
                $read = $this->actingAs($user)->getJson("/api/v1/tasks/{$task->id}/comments");
                $write = $this->actingAs($user)->postJson("/api/v1/tasks/{$task->id}/subtasks", ['text' => 'x']);
                $mayAccess ? $read->assertOk() : $read->assertForbidden();
                $mayAccess ? $write->assertCreated() : $write->assertForbidden();

                if (! $mayAccess) {
                    continue;
                }
                $edit = $this->actingAs($user)->patchJson("/api/v1/tasks/{$task->id}/comments/{$comment->id}", ['body' => 'edit']);
                $author->is($user) ? $edit->assertOk() : $edit->assertForbidden();
            }
            foreach ($users as $user) {
                $mayAccess = $user->is($admin) || $task->owner_id === $user->id || in_array($user->id, $memberIds, true);
                if (! $mayAccess || ! ($user->is($author) || $user->is($admin))) {
                    $this->actingAs($user)->deleteJson("/api/v1/tasks/{$task->id}/comments/{$comment->id}")->assertForbidden();
                }
            }
            $this->assertNotNull($comment->fresh());
            $deleter = $author->is($admin) || ! in_array($author->id, [...$memberIds, $task->owner_id], true) ? $admin : $author;
            $this->actingAs($deleter)->deleteJson("/api/v1/tasks/{$task->id}/comments/{$comment->id}")->assertNoContent();
        }
    }
}
