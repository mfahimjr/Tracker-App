<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

// tracker-2-phase2-extras, requirements 2.1 and 2.2.
class ProjectFilterApiTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_unknown_sort_malformed_date_and_inverted_range_return_422(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)->getJson('/api/v1/projects?sort=password')->assertUnprocessable()->assertJsonValidationErrors('sort');
        $this->actingAs($admin)->getJson('/api/v1/projects?deadline_from=12/01/2026')->assertUnprocessable()->assertJsonValidationErrors('deadline_from');
        $this->actingAs($admin)->getJson('/api/v1/projects?deadline_from=2026-12-31&deadline_to=2026-12-01')
            ->assertUnprocessable()->assertJsonValidationErrors('deadline_to');
    }

    public function test_search_is_case_insensitive_over_name_and_client_and_wildcards_are_literal(): void
    {
        $admin = $this->userWithRole('Admin');
        Project::factory()->create(['name' => 'Alpha Portal', 'client_name' => 'Zeta Corp']);
        Project::factory()->create(['name' => '100% Done', 'client_name' => 'Other']);
        Project::factory()->create(['name' => 'snake_case', 'client_name' => 'Other']);
        Project::factory()->create(['name' => 'snakeXcase', 'client_name' => 'Other']);

        $names = fn (string $q) => collect($this->actingAs($admin)->getJson('/api/v1/projects?search='.urlencode($q))->assertOk()->json('data'))->pluck('name')->sort()->values()->all();

        $this->assertSame(['Alpha Portal'], $names('ALPHA'));
        $this->assertSame(['Alpha Portal'], $names('zeta corp'));
        $this->assertSame(['100% Done'], $names('%'));
        $this->assertSame(['snake_case'], $names('snake_'));
    }

    public function test_client_owner_deadline_and_sort_filters_combine(): void
    {
        $admin = $this->userWithRole('Admin');
        $owner = $this->userWithRole('Staff');
        Project::factory()->create(['name' => 'A', 'client_name' => 'Acme', 'owner_id' => $owner->id, 'deadline' => '2026-06-10']);
        Project::factory()->create(['name' => 'B', 'client_name' => 'Acme', 'owner_id' => $owner->id, 'deadline' => '2026-07-10']);
        Project::factory()->create(['name' => 'C', 'client_name' => 'Acme', 'deadline' => '2026-06-20']);
        Project::factory()->create(['name' => 'D', 'client_name' => 'Zed', 'owner_id' => $owner->id, 'deadline' => '2026-06-15']);

        $res = $this->actingAs($admin)->getJson("/api/v1/projects?client=acme&owner_id={$owner->id}&deadline_from=2026-06-01&deadline_to=2026-06-30&sort=deadline&direction=desc")->assertOk();

        $this->assertSame(['A'], collect($res->json('data'))->pluck('name')->all());
        $all = $this->actingAs($admin)->getJson('/api/v1/projects?client=acme&sort=deadline&direction=desc')->json('data');
        $this->assertSame(['B', 'C', 'A'], collect($all)->pluck('name')->all());
    }

    public function test_staff_filters_never_widen_visibility(): void
    {
        $staff = $this->userWithRole('Staff');
        Project::factory()->create(['name' => 'Mine', 'owner_id' => $staff->id]);
        Project::factory()->create(['name' => 'Hidden']);

        $res = $this->actingAs($staff)->getJson('/api/v1/projects?search=i')->assertOk();

        $this->assertSame(['Mine'], collect($res->json('data'))->pluck('name')->all());
    }
}
