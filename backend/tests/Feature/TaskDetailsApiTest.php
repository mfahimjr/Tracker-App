<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

// tracker-2-phase2-extras, requirements 5.2 to 5.8.
class TaskDetailsApiTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_requires_authentication(): void
    {
        $task = Task::factory()->create();

        $this->getJson("/api/v1/tasks/{$task->id}/subtasks")->assertUnauthorized();
        $this->postJson("/api/v1/tasks/{$task->id}/comments", ['body' => 'x'])->assertUnauthorized();
    }

    public function test_description_is_editable_by_item_owner_project_owner_and_manager_only(): void
    {
        $itemOwner = $this->userWithRole('Staff');
        $projectOwner = $this->userWithRole('Staff');
        $member = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->create(['owner_id' => $projectOwner->id]);
        $project->members()->attach([$itemOwner->id, $member->id]);
        $task = Task::factory()->create(['project_id' => $project->id, 'owner_id' => $itemOwner->id]);

        foreach ([$itemOwner, $projectOwner, $admin] as $i => $user) {
            $this->actingAs($user)->patchJson("/api/v1/tasks/{$task->id}", ['description' => "By $i"])
                ->assertOk()->assertJsonPath('data.description', "By $i");
        }
        $this->actingAs($member)->patchJson("/api/v1/tasks/{$task->id}", ['description' => 'Nope'])->assertForbidden();
        $this->assertSame('By 2', $task->refresh()->description);
    }

    public function test_project_owner_cannot_change_other_fields_and_description_is_limited_to_5000(): void
    {
        $projectOwner = $this->userWithRole('Staff');
        $project = Project::factory()->create(['owner_id' => $projectOwner->id]);
        $task = Task::factory()->create(['project_id' => $project->id]);

        $this->actingAs($projectOwner)->patchJson("/api/v1/tasks/{$task->id}", ['done' => true])->assertForbidden();
        $this->actingAs($projectOwner)->patchJson("/api/v1/tasks/{$task->id}", ['description' => 'ok', 'text' => 'Renamed'])->assertForbidden();
        $this->actingAs($projectOwner)->patchJson("/api/v1/tasks/{$task->id}", ['description' => str_repeat('a', 5001)])
            ->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->actingAs($projectOwner)->patchJson("/api/v1/tasks/{$task->id}", ['description' => str_repeat('a', 5000)])->assertOk();
    }

    public function test_description_can_be_set_when_creating_an_item(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->create();

        $this->actingAs($admin)->postJson("/api/v1/projects/{$project->id}/tasks", ['text' => 'A', 'description' => 'Details'])
            ->assertCreated()->assertJsonPath('data.description', 'Details');
    }

    public function test_subtasks_crud_keeps_the_item_open_and_caps_at_30(): void
    {
        $admin = $this->userWithRole('Admin');
        $task = Task::factory()->create();

        $first = $this->actingAs($admin)->postJson("/api/v1/tasks/{$task->id}/subtasks", ['text' => ' One '])
            ->assertCreated()->assertJsonPath('data.text', 'One')->assertJsonPath('data.done', false)->json('data.id');
        $this->actingAs($admin)->patchJson("/api/v1/tasks/{$task->id}/subtasks/$first", ['done' => true])->assertOk()->assertJsonPath('data.done', true);
        $this->assertNull($task->refresh()->completed_at, 'Finishing every subtask does not complete the item');

        for ($i = 2; $i <= 30; $i++) {
            $this->actingAs($admin)->postJson("/api/v1/tasks/{$task->id}/subtasks", ['text' => "S$i"])->assertCreated();
        }
        $this->actingAs($admin)->postJson("/api/v1/tasks/{$task->id}/subtasks", ['text' => 'S31'])->assertUnprocessable()->assertJsonValidationErrors('text');
        $this->actingAs($admin)->postJson("/api/v1/tasks/{$task->id}/subtasks", ['text' => str_repeat('x', 201)])->assertUnprocessable();
        $list = $this->actingAs($admin)->getJson("/api/v1/tasks/{$task->id}/subtasks")->assertOk();
        $this->assertCount(30, $list->json('data'));
        $this->assertSame(range(1, 30), array_column($list->json('data'), 'position'));
        $this->actingAs($admin)->deleteJson("/api/v1/tasks/{$task->id}/subtasks/$first")->assertNoContent();
    }

    public function test_subtask_of_another_task_is_not_found_through_this_task(): void
    {
        $admin = $this->userWithRole('Admin');
        [$a, $b] = Task::factory()->count(2)->create();
        $sub = $b->subtasks()->create(['text' => 'B only']);

        $this->actingAs($admin)->patchJson("/api/v1/tasks/{$a->id}/subtasks/{$sub->id}", ['done' => true])->assertNotFound();
        $this->actingAs($admin)->deleteJson("/api/v1/tasks/{$a->id}/subtasks/{$sub->id}")->assertNotFound();
    }

    public function test_comments_oldest_first_with_author_and_edit_delete_rules(): void
    {
        $owner = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->create(['owner_id' => $owner->id]);
        $project->members()->attach($other->id);
        $task = Task::factory()->create(['project_id' => $project->id, 'owner_id' => $owner->id]);

        $mine = $this->actingAs($owner)->postJson("/api/v1/tasks/{$task->id}/comments", ['body' => '<b>first</b>'])
            ->assertCreated()->assertJsonPath('data.body', '<b>first</b>')->assertJsonPath('data.author.id', $owner->id)
            ->assertJsonPath('data.can_edit', true)->json('data.id');
        $this->actingAs($other)->postJson("/api/v1/tasks/{$task->id}/comments", ['body' => 'second'])->assertCreated();

        $bodies = $this->actingAs($admin)->getJson("/api/v1/tasks/{$task->id}/comments")->assertOk()->json('data.*.body');
        $this->assertSame(['<b>first</b>', 'second'], $bodies);

        $this->actingAs($other)->patchJson("/api/v1/tasks/{$task->id}/comments/$mine", ['body' => 'hijack'])->assertForbidden();
        $this->actingAs($other)->deleteJson("/api/v1/tasks/{$task->id}/comments/$mine")->assertForbidden();
        $this->actingAs($admin)->patchJson("/api/v1/tasks/{$task->id}/comments/$mine", ['body' => 'admin edit'])->assertForbidden();
        $this->actingAs($owner)->patchJson("/api/v1/tasks/{$task->id}/comments/$mine", ['body' => 'edited'])->assertOk()->assertJsonPath('data.body', 'edited');
        $this->actingAs($admin)->deleteJson("/api/v1/tasks/{$task->id}/comments/$mine")->assertNoContent();
        $this->assertDatabaseCount('task_comments', 1);
    }

    public function test_comment_body_is_validated(): void
    {
        $admin = $this->userWithRole('Admin');
        $task = Task::factory()->create();

        foreach (['', str_repeat('a', 2001)] as $body) {
            $this->actingAs($admin)->postJson("/api/v1/tasks/{$task->id}/comments", ['body' => $body])->assertUnprocessable()->assertJsonValidationErrors('body');
        }
        $this->actingAs($admin)->postJson("/api/v1/tasks/{$task->id}/comments", ['body' => str_repeat('a', 2000)])->assertCreated();
    }

    public function test_staff_outside_the_project_get_403_on_every_subtask_and_comment_route(): void
    {
        $outsider = $this->userWithRole('Staff');
        $task = Task::factory()->create();
        $sub = $task->subtasks()->create(['text' => 's']);
        $comment = TaskComment::create(['task_id' => $task->id, 'user_id' => $task->owner_id, 'body' => 'c']);
        $base = "/api/v1/tasks/{$task->id}";

        $this->actingAs($outsider)->getJson("$base/subtasks")->assertForbidden();
        $this->actingAs($outsider)->postJson("$base/subtasks", ['text' => 'x'])->assertForbidden();
        $this->actingAs($outsider)->patchJson("$base/subtasks/{$sub->id}", ['done' => true])->assertForbidden();
        $this->actingAs($outsider)->deleteJson("$base/subtasks/{$sub->id}")->assertForbidden();
        $this->actingAs($outsider)->getJson("$base/comments")->assertForbidden();
        $this->actingAs($outsider)->postJson("$base/comments", ['body' => 'x'])->assertForbidden();
        $this->actingAs($outsider)->patchJson("$base/comments/{$comment->id}", ['body' => 'x'])->assertForbidden();
        $this->actingAs($outsider)->deleteJson("$base/comments/{$comment->id}")->assertForbidden();
    }

    public function test_item_owner_outside_the_project_keeps_access(): void
    {
        $assignee = $this->userWithRole('Staff');
        $task = Task::factory()->create(['owner_id' => $assignee->id]);

        $this->actingAs($assignee)->getJson("/api/v1/tasks/{$task->id}/comments")->assertOk();
    }

    public function test_staff_still_complete_only_their_own_items(): void
    {
        $member = $this->userWithRole('Staff');
        $project = Project::factory()->create();
        $project->members()->attach($member->id);
        $task = Task::factory()->create(['project_id' => $project->id]);

        $this->actingAs($member)->patchJson("/api/v1/tasks/{$task->id}", ['done' => true])->assertForbidden();
    }

    public function test_comment_notifies_item_owner_and_project_owner_once_each_except_the_author(): void
    {
        $itemOwner = $this->userWithRole('Staff');
        $projectOwner = $this->userWithRole('Staff');
        $commenter = $this->userWithRole('Staff');
        $bystander = $this->userWithRole('Staff');
        $project = Project::factory()->create(['owner_id' => $projectOwner->id]);
        $project->members()->attach([$itemOwner->id, $commenter->id, $bystander->id]);
        $task = Task::factory()->create(['project_id' => $project->id, 'owner_id' => $itemOwner->id, 'text' => 'Write spec']);

        $id = $this->actingAs($commenter)->postJson("/api/v1/tasks/{$task->id}/comments", ['body' => 'Looks good'])->assertCreated()->json('data.id');

        $this->assertSame(1, $itemOwner->notifications()->where('type', 'task_comment')->count());
        $this->assertSame(1, $projectOwner->notifications()->where('type', 'task_comment')->count());
        $this->assertSame(0, $commenter->notifications()->count());
        $this->assertSame(0, $bystander->notifications()->count());
        $stored = $itemOwner->notifications()->first();
        $this->assertSame(['task_id' => $task->id, 'comment_id' => $id], collect($stored->data)->only(['task_id', 'comment_id'])->all());
        $this->assertStringNotContainsString('Looks good', json_encode($stored->data), 'Identifiers only');

        $shown = $this->actingAs($itemOwner)->getJson('/api/v1/notifications')->assertOk()->json('data.0');
        $this->assertSame($commenter->name.' commented on an action item', $shown['title']);
        $this->assertSame(['type' => 'task', 'id' => $task->id, 'project_id' => $project->id], $shown['related']);
    }

    public function test_one_person_who_owns_both_is_notified_once_and_the_author_is_skipped(): void
    {
        $both = $this->userWithRole('Staff');
        $project = Project::factory()->create(['owner_id' => $both->id]);
        $task = Task::factory()->create(['project_id' => $project->id, 'owner_id' => $both->id]);
        $commenter = User::factory()->create(['is_active' => true]);
        $project->members()->attach($commenter->id);

        $this->actingAs($commenter)->postJson("/api/v1/tasks/{$task->id}/comments", ['body' => 'hi'])->assertCreated();
        $this->actingAs($both)->postJson("/api/v1/tasks/{$task->id}/comments", ['body' => 'own comment'])->assertCreated();

        $this->assertSame(1, $both->notifications()->count());
    }
}
