<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Project;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Phase 2 completion, Requirement 19.
class SearchApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_guests_and_query_length(): void
    {
        $this->getJson('/api/v1/search?q=ab')->assertUnauthorized();
        $staff = $this->userWithRole('Staff');
        $this->actingAs($staff)->getJson('/api/v1/search?q=a')->assertUnprocessable();
        $this->actingAs($staff)->getJson('/api/v1/search?q='.str_repeat('a', 101))->assertUnprocessable();
    }

    public function test_results_are_visible_matching_and_limited(): void
    {
        $staff = $this->userWithRole('Staff');
        $other = User::factory()->create();
        $mine = Project::factory()->create(['name' => 'Alpha portal', 'owner_id' => $staff->id]);
        $hidden = Project::factory()->create(['name' => 'Alpha secret', 'owner_id' => $other->id]);
        foreach (range(1, 7) as $i) {
            Task::factory()->create(['project_id' => $mine->id, 'text' => "Alpha task {$i}"]);
        }
        Task::factory()->create(['project_id' => $hidden->id, 'text' => 'Alpha hidden task']);
        Contact::factory()->create(['name' => 'Alpha Contact']);
        Contact::factory()->create(['name' => 'Alpha Archived', 'archived_at' => now()]);
        Reminder::factory()->create(['creator_id' => $staff->id, 'recipient_id' => $staff->id, 'text' => 'Alpha reminder']);
        Reminder::factory()->create(['creator_id' => $other->id, 'recipient_id' => $other->id, 'text' => 'Alpha not mine']);

        $data = $this->actingAs($staff)->getJson('/api/v1/search?q=ALPHA')->assertOk()->json('data');

        $this->assertSame(['Alpha portal'], array_column($data['projects'], 'title'));
        $this->assertSame(['Alpha task 1', 'Alpha task 2', 'Alpha task 3', 'Alpha task 4', 'Alpha task 5'], array_column($data['tasks'], 'title'));
        $this->assertSame(['Alpha Contact'], array_column($data['contacts'], 'title'));
        $this->assertSame(['Alpha reminder'], array_column($data['reminders'], 'title'));
        $this->assertSame($mine->id, $data['tasks'][0]['project_id']);
    }

    public function test_wildcards_are_literal(): void
    {
        $admin = $this->userWithRole('Admin');
        Project::factory()->create(['name' => 'Growth 100% plan']);
        Project::factory()->create(['name' => 'Growth 1000 plan']);

        $titles = array_column($this->actingAs($admin)->getJson('/api/v1/search?q='.urlencode('0%'))->json('data.projects'), 'title');
        $this->assertSame(['Growth 100% plan'], $titles);
    }
}
