<?php

namespace Tests\Feature;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

// tracker-2-phase2-extras, requirements 3.6, 3.7, 3.10, 4.1 to 4.4.
class ProjectActivityApiTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_requires_authentication(): void
    {
        $project = Project::factory()->create();

        $this->getJson("/api/v1/projects/{$project->id}/activity")->assertUnauthorized();
        $this->postJson("/api/v1/projects/{$project->id}/members", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/projects/{$project->id}/members/1")->assertUnauthorized();
    }

    public function test_project_stage_and_task_changes_appear_newest_first_with_actor_and_text(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->withStages(StageStatus::NotStarted)->create(['name' => 'Portal']);

        $this->actingAs($admin)->patchJson("/api/v1/projects/{$project->id}", ['name' => 'Portal v2'])->assertOk();
        $this->actingAs($admin)->patchJson("/api/v1/projects/{$project->id}/stages/1", ['status' => 'In progress'])->assertOk();
        $taskId = $this->actingAs($admin)->postJson("/api/v1/projects/{$project->id}/tasks", ['text' => 'Draft agenda'])->json('data.id');
        $this->actingAs($admin)->patchJson("/api/v1/tasks/$taskId", ['done' => true])->assertOk();

        $res = $this->actingAs($admin)->getJson("/api/v1/projects/{$project->id}/activity")->assertOk();
        $texts = collect($res->json('data'))->pluck('text')->all();

        $this->assertSame($admin->name.' completed action item "Draft agenda"', $texts[0]);
        $this->assertContains($admin->name.' created action item "Draft agenda"', $texts);
        $this->assertContains($admin->name.' updated stage "Fact Finding"', $texts);
        $this->assertContains($admin->name.' updated project "Portal v2"', $texts);
        $this->assertSame($admin->id, $res->json('data.0.actor.id'));
        $this->assertMatchesRegularExpression('/Z$/', $res->json('data.0.created_at'));
        $ids = collect($res->json('data'))->pluck('id')->all();
        $sorted = $ids;
        rsort($sorted);
        $this->assertSame($sorted, $ids);
    }

    public function test_text_uses_the_current_user_name_and_unavailable_for_deleted_subjects(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->create();
        $task = $this->actingAs($admin)->postJson("/api/v1/projects/{$project->id}/tasks", ['text' => 'Temp'])->json('data.id');
        $admin->update(['name' => 'Renamed Person']);
        $this->actingAs($admin)->deleteJson("/api/v1/tasks/$task")->assertNoContent();

        $res = $this->actingAs($admin)->getJson("/api/v1/projects/{$project->id}/activity")->assertOk();

        $this->assertSame('Renamed Person deleted action item "Temp"', $res->json('data.0.text'));
        $this->assertSame('Renamed Person', $res->json('data.1.actor.name'));
    }

    public function test_activity_is_paginated_25_per_page_and_filterable_by_task(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->create();
        $tasks = Task::factory()->count(2)->create(['project_id' => $project->id]);
        for ($i = 0; $i < 30; $i++) {
            $tasks[0]->update(['text' => "Edit $i"]);
        }

        $page = $this->actingAs($admin)->getJson("/api/v1/projects/{$project->id}/activity")->assertOk();
        $this->assertCount(25, $page->json('data'));
        $this->assertSame(2, $page->json('meta.last_page'));

        $only = $this->actingAs($admin)->getJson("/api/v1/projects/{$project->id}/activity?task_id={$tasks[1]->id}")->assertOk();
        $this->assertCount(1, $only->json('data'));
        $this->assertSame('created', $only->json('data.0.event'));
    }

    public function test_staff_sees_only_projects_they_belong_to_and_other_projects_are_404(): void
    {
        $staff = $this->userWithRole('Staff');
        $mine = Project::factory()->create(['owner_id' => $staff->id]);
        $other = Project::factory()->create();
        $mine->update(['name' => 'Changed']);

        $this->actingAs($staff)->getJson("/api/v1/projects/{$mine->id}/activity")->assertOk();
        $this->actingAs($staff)->getJson("/api/v1/projects/{$other->id}/activity")->assertNotFound();
        $this->actingAs($staff)->getJson('/api/v1/projects/999999/activity')->assertNotFound();
    }

    public function test_activity_of_another_project_never_leaks_into_the_feed(): void
    {
        $admin = $this->userWithRole('Admin');
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        Task::factory()->create(['project_id' => $b->id, 'text' => 'Secret B']);

        $texts = collect($this->actingAs($admin)->getJson("/api/v1/projects/{$a->id}/activity")->json('data'))->pluck('text')->implode('|');

        $this->assertStringNotContainsString('Secret B', $texts);
    }

    public function test_owner_adds_and_removes_members_and_each_change_is_logged(): void
    {
        $owner = $this->userWithRole('Staff');
        $member = User::factory()->create(['is_active' => true]);
        $project = Project::factory()->create(['owner_id' => $owner->id]);

        $this->actingAs($owner)->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $member->id])
            ->assertCreated()->assertJsonPath('data.0.id', $member->id);
        $this->actingAs($owner)->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $member->id])->assertCreated();
        $this->assertSame(1, $project->members()->count());

        $this->actingAs($owner)->deleteJson("/api/v1/projects/{$project->id}/members/{$member->id}")->assertNoContent();
        $this->actingAs($owner)->deleteJson("/api/v1/projects/{$project->id}/members/{$member->id}")->assertNotFound();

        $events = Activity::where('log_name', 'project.'.$project->id)->whereIn('event', ['member_added', 'member_removed'])->pluck('event')->all();
        $this->assertSame(['member_added', 'member_removed'], $events);
        $texts = collect($this->actingAs($owner)->getJson("/api/v1/projects/{$project->id}/activity")->json('data'))->pluck('text')->all();
        $this->assertContains($owner->name.' added '.$member->name.' to the team', $texts);
    }

    public function test_member_changes_are_denied_to_non_owner_staff_and_validated(): void
    {
        $owner = $this->userWithRole('Staff');
        $memberStaff = $this->userWithRole('Staff');
        $outsider = $this->userWithRole('Staff');
        $inactive = User::factory()->create(['is_active' => false]);
        $project = Project::factory()->create(['owner_id' => $owner->id]);
        $project->members()->attach($memberStaff->id);

        $this->actingAs($memberStaff)->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $outsider->id])->assertForbidden();
        $this->actingAs($memberStaff)->deleteJson("/api/v1/projects/{$project->id}/members/{$memberStaff->id}")->assertForbidden();
        $this->actingAs($outsider)->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $outsider->id])->assertNotFound();
        $this->actingAs($owner)->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $inactive->id])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->assertSame(1, $project->members()->count());
    }

    public function test_manager_can_manage_members_of_any_project_and_membership_widens_staff_access(): void
    {
        $admin = $this->userWithRole('Admin');
        $staff = $this->userWithRole('Staff');
        $project = Project::factory()->create();

        $this->actingAs($staff)->getJson("/api/v1/projects/{$project->id}/activity")->assertNotFound();
        $this->actingAs($admin)->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $staff->id])->assertCreated();
        $this->actingAs($staff)->getJson("/api/v1/projects/{$project->id}/activity")->assertOk();
    }
}
