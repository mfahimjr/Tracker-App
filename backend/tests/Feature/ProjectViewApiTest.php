<?php

namespace Tests\Feature;

use App\Models\ProjectView;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

// tracker-2-phase2-extras, requirements 2.4 to 2.7.
class ProjectViewApiTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/project-views')->assertUnauthorized();
        $this->postJson('/api/v1/project-views', [])->assertUnauthorized();
    }

    public function test_user_saves_lists_renames_and_deletes_a_view(): void
    {
        $user = $this->userWithRole('Staff');

        $id = $this->actingAs($user)->postJson('/api/v1/project-views', [
            'name' => ' Overdue ones ', 'filters' => ['view' => 'board', 'status' => 'Overdue', 'sort' => 'deadline', 'direction' => 'asc'],
        ])->assertCreated()->assertJsonPath('data.name', 'Overdue ones')->assertJsonPath('data.filters.status', 'Overdue')->json('data.id');

        $this->actingAs($user)->getJson('/api/v1/project-views')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($user)->patchJson("/api/v1/project-views/$id", ['name' => 'Late'])
            ->assertOk()->assertJsonPath('data.name', 'Late')->assertJsonPath('data.filters.view', 'board');
        $this->actingAs($user)->deleteJson("/api/v1/project-views/$id")->assertNoContent();
        $this->assertDatabaseCount('project_views', 0);
    }

    public function test_staff_cannot_touch_another_users_view(): void
    {
        $owner = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');
        $view = ProjectView::create(['user_id' => $owner->id, 'name' => 'Mine', 'name_key' => 'mine', 'filters' => ['status' => 'Ongoing']]);

        $this->actingAs($other)->patchJson("/api/v1/project-views/{$view->id}", ['name' => 'Stolen'])->assertForbidden();
        $this->actingAs($other)->deleteJson("/api/v1/project-views/{$view->id}")->assertForbidden();
        $this->actingAs($other)->getJson('/api/v1/project-views')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame('Mine', $view->refresh()->name);
    }

    public function test_name_is_unique_per_user_ignoring_case_but_not_across_users(): void
    {
        $a = $this->userWithRole('Staff');
        $b = $this->userWithRole('Staff');
        $payload = ['name' => 'Hot', 'filters' => ['status' => 'Ongoing']];

        $this->actingAs($a)->postJson('/api/v1/project-views', $payload)->assertCreated();
        $this->actingAs($a)->postJson('/api/v1/project-views', ['name' => 'hOT'] + $payload)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($b)->postJson('/api/v1/project-views', $payload)->assertCreated();
    }

    public function test_name_length_and_blank_are_validated(): void
    {
        $user = $this->userWithRole('Staff');

        foreach (['', '   ', str_repeat('x', 61)] as $name) {
            $this->actingAs($user)->postJson('/api/v1/project-views', ['name' => $name, 'filters' => []])
                ->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        $this->actingAs($user)->postJson('/api/v1/project-views', ['name' => str_repeat('x', 60), 'filters' => []])->assertCreated();
    }

    public function test_at_most_twenty_views_per_user(): void
    {
        $user = $this->userWithRole('Staff');
        for ($i = 1; $i <= 20; $i++) {
            $this->actingAs($user)->postJson('/api/v1/project-views', ['name' => "View $i", 'filters' => ['search' => 'x']])->assertCreated();
        }

        $this->actingAs($user)->postJson('/api/v1/project-views', ['name' => 'View 21', 'filters' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertSame(20, ProjectView::where('user_id', $user->id)->count());
    }

    public function test_only_filter_values_are_accepted(): void
    {
        $user = $this->userWithRole('Staff');

        $this->actingAs($user)->postJson('/api/v1/project-views', ['name' => 'x', 'filters' => ['projects' => [1, 2]]])
            ->assertUnprocessable()->assertJsonValidationErrors('filters');
        $this->actingAs($user)->postJson('/api/v1/project-views', ['name' => 'x', 'filters' => ['view' => 'gantt']])
            ->assertUnprocessable()->assertJsonValidationErrors('filters.view');
    }
}
