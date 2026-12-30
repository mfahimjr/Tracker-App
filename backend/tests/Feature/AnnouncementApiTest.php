<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/announcements')->assertUnauthorized();
    }

    public function test_staff_post_waits_for_approval_and_admin_post_is_live(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');

        $this->actingAs($staff)->postJson('/api/v1/announcements', ['title' => 'Hi', 'body' => 'Body', 'pinned' => true])
            ->assertCreated()->assertJsonPath('data.status', 'Pending')->assertJsonPath('data.pinned', false);
        $this->actingAs($admin)->postJson('/api/v1/announcements', ['title' => 'Hello', 'body' => 'Body'])
            ->assertCreated()->assertJsonPath('data.status', 'Approved');
    }

    public function test_staff_see_published_and_own_but_not_others_pending_or_scheduled(): void
    {
        $staff = $this->userWithRole('Staff');
        Announcement::factory()->approved()->create(['title' => 'Live']);
        Announcement::factory()->create(['title' => 'Mine', 'author_id' => $staff->id]);
        Announcement::factory()->create(['title' => 'Other pending']);
        Announcement::factory()->approved()->create(['title' => 'Scheduled', 'publish_at' => now()->addWeek()]);

        $titles = collect($this->actingAs($staff)->getJson('/api/v1/announcements')->assertOk()->json('data'))->pluck('title')->sort()->values()->all();

        $this->assertSame(['Live', 'Mine'], $titles);
    }

    public function test_pinned_announcements_come_first(): void
    {
        $staff = $this->userWithRole('Staff');
        Announcement::factory()->approved()->create(['title' => 'Pinned', 'pinned' => true, 'created_at' => now()->subWeek()]);
        Announcement::factory()->approved()->create(['title' => 'Newer']);

        $this->actingAs($staff)->getJson('/api/v1/announcements')->assertOk()->assertJsonPath('data.0.title', 'Pinned');
    }

    public function test_only_managers_approve_or_reject(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $a = Announcement::factory()->create();

        $this->actingAs($staff)->postJson("/api/v1/announcements/{$a->id}/approve")->assertForbidden();
        $this->actingAs($admin)->postJson("/api/v1/announcements/{$a->id}/reject")
            ->assertOk()->assertJsonPath('data.status', 'Rejected');
        $this->actingAs($admin)->postJson("/api/v1/announcements/{$a->id}/approve")->assertUnprocessable();
    }

    public function test_author_edits_own_pending_post_but_not_once_approved(): void
    {
        $staff = $this->userWithRole('Staff');
        $pending = Announcement::factory()->create(['author_id' => $staff->id]);
        $approved = Announcement::factory()->approved()->create(['author_id' => $staff->id]);

        $this->actingAs($staff)->patchJson("/api/v1/announcements/{$pending->id}", ['title' => 'Edited'])
            ->assertOk()->assertJsonPath('data.title', 'Edited');
        $this->actingAs($staff)->patchJson("/api/v1/announcements/{$approved->id}", ['title' => 'Edited'])->assertForbidden();
    }

    public function test_search_matches_title_or_body(): void
    {
        $admin = $this->userWithRole('Admin');
        Announcement::factory()->approved()->create(['title' => 'Fire drill', 'body' => 'x']);
        Announcement::factory()->approved()->create(['title' => 'Other', 'body' => 'Bring a fire extinguisher']);
        Announcement::factory()->approved()->create(['title' => 'Unrelated', 'body' => 'y']);

        $this->actingAs($admin)->getJson('/api/v1/announcements?search=FIRE')->assertOk()->assertJsonCount(2, 'data');
    }
}
