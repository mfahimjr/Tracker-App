<?php

namespace Tests\Feature;

use App\Enums\LeaveAction;
use App\Enums\LeaveType;
use App\Enums\LocationVerification;
use App\Enums\NotificationCategory;
use App\Enums\StageStatus;
use App\Models\AttendanceRecord;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkLocation;
use App\Notifications\LeaveNotification;
use App\Notifications\TrackerNotification;
use App\Support\Preferences;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Phase 2 completion, Requirements 12 to 15.
class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        // 10:00 on 9 December in Kuala Lumpur.
        $this->travelTo(CarbonImmutable::parse('2026-12-09 02:00:00', 'UTC'));
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(['is_active' => true, ...$attributes]);
        $user->assignRole($role);

        return $user;
    }

    private function send(User $user, string $type, string $key, array $payload, NotificationCategory $category = NotificationCategory::Reminders): void
    {
        $user->notifyNow(new TrackerNotification($category, $type, $key, $payload));
    }

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->getJson('/api/v1/notifications/unread-count')->assertUnauthorized();
        $this->postJson('/api/v1/notifications/read-all')->assertUnauthorized();
    }

    public function test_same_key_is_stored_once_per_recipient(): void
    {
        $user = $this->userWithRole('Staff');
        $this->send($user, 'reminder', 'reminder:1', ['reminder_id' => 1]);
        $this->send($user, 'reminder', 'reminder:1', ['reminder_id' => 1]);

        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_announcement_sources_notify_managers_and_authors(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $ceo = $this->userWithRole('CEO');
        $this->userWithRole('Admin', ['is_active' => false]);

        $id = $this->actingAs($staff)->postJson('/api/v1/announcements', ['title' => 'Townhall', 'body' => 'Body'])->json('data.id');
        $this->assertSame(1, $admin->notifications()->where('category', 'announcements')->count());
        $this->assertSame(1, $ceo->notifications()->count());
        $this->assertSame(0, $staff->notifications()->count());

        $this->actingAs($admin)->postJson("/api/v1/announcements/{$id}/approve")->assertOk();
        $this->actingAs($staff)->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.title', 'Your announcement was approved')
            ->assertJsonPath('data.0.related.status', 'Approved');
    }

    public function test_flagged_clock_in_notifies_managers_without_location_data(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        WorkLocation::create(['name' => 'HQ', 'latitude' => 3.1478, 'longitude' => 101.6953, 'radius_m' => 200, 'is_office' => true]);

        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-in', [
            'place' => 'WFO', 'latitude' => 3.30, 'longitude' => 101.80, 'accuracy' => 10,
        ])->assertCreated();

        $item = $this->actingAs($admin)->getJson('/api/v1/notifications?category=attendance')->assertOk()->json('data.0');
        $this->assertSame('Clock-in needs review', $item['title']);
        $this->assertStringNotContainsString('3.3', $item['description']);
        $this->assertStringNotContainsString('101.8', json_encode(DatabaseNotification::query()->first()->data));
        $this->assertSame(0, $staff->notifications()->count());
    }

    public function test_leave_text_masks_medical_type_and_hides_reason(): void
    {
        $staff = $this->userWithRole('Staff');
        $leave = LeaveRequest::factory()->create(['user_id' => $staff->id, 'type' => LeaveType::Medical, 'reason' => 'Secret surgery']);
        $staff->notifyNow(new LeaveNotification($leave->id, LeaveAction::Approved, 1));

        $item = $this->actingAs($staff)->getJson('/api/v1/notifications')->assertOk()->json('data.0');
        $this->assertSame('leave', $item['category']);
        $this->assertStringContainsString('Medical leave', $item['description']);
        $this->assertStringNotContainsString('Secret', json_encode($item));
    }

    public function test_deleted_or_hidden_records_show_as_unavailable(): void
    {
        $staff = $this->userWithRole('Staff');
        $project = Project::factory()->create(); // staff is not a member
        $this->send($staff, 'project_deadline', 'project_deadline:'.$project->id.':x', ['project_id' => $project->id], NotificationCategory::ProjectDeadlines);
        $this->send($staff, 'reminder', 'reminder:999', ['reminder_id' => 999]);

        $items = $this->actingAs($staff)->getJson('/api/v1/notifications')->assertOk()->json('data');
        foreach ($items as $item) {
            $this->assertSame('This item is no longer available', $item['description']);
            $this->assertNull($item['related']);
        }
    }

    public function test_read_rules_unread_count_and_scope(): void
    {
        $me = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');
        $this->send($me, 'reminder', 'r:1', ['reminder_id' => 1]);
        $this->send($me, 'reminder', 'r:2', ['reminder_id' => 2]);
        $this->send($me, 'project_deadline', 'p:1', ['project_id' => 1], NotificationCategory::ProjectDeadlines);
        $this->send($other, 'reminder', 'r:3', ['reminder_id' => 3]);
        $id = $me->notifications()->first()->id;
        $otherId = $other->notifications()->first()->id;

        $this->actingAs($me)->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 3);
        $this->actingAs($me)->postJson("/api/v1/notifications/{$otherId}/read")->assertNotFound();

        $first = $this->actingAs($me)->postJson("/api/v1/notifications/{$id}/read")->assertOk()->json('data.read_at');
        $this->travel(10)->minutes();
        $this->assertSame($first, $this->actingAs($me)->postJson("/api/v1/notifications/{$id}/read")->json('data.read_at'));

        $this->actingAs($me)->postJson('/api/v1/notifications/read-all', ['category' => 'project_deadlines'])->assertJsonPath('data.marked', 1);
        $this->actingAs($me)->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 1);
        $this->assertCount(1, $this->actingAs($me)->getJson('/api/v1/notifications?filter=unread')->json('data'));
        $this->actingAs($me)->getJson('/api/v1/notifications?category=payroll')->assertUnprocessable();
        $this->actingAs($me)->postJson('/api/v1/notifications/read-all')->assertJsonPath('data.marked', 1);
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_deadline_check_notifies_due_overdue_and_near_once(): void
    {
        $owner = $this->userWithRole('Admin');
        $member = $this->userWithRole('Staff');
        $inactive = $this->userWithRole('Staff', ['is_active' => false]);
        $project = Project::factory()->withStages(StageStatus::InProgress)->create(['owner_id' => $owner->id, 'deadline' => '2026-12-12']);
        $project->members()->attach([$member->id, $owner->id, $inactive->id]);
        $late = Project::factory()->withStages(StageStatus::InProgress)->create(['owner_id' => $owner->id, 'deadline' => '2026-12-05']);
        Project::factory()->withStages(StageStatus::Complete)->create(['owner_id' => $owner->id, 'deadline' => '2026-12-10']);
        Project::factory()->withStages(StageStatus::InProgress)->create(['owner_id' => $owner->id, 'deadline' => '2026-11-20']); // outside the 7-day window

        Task::factory()->create(['project_id' => $project->id, 'owner_id' => $member->id, 'due_date' => '2026-12-09']);
        Task::factory()->create(['project_id' => $project->id, 'owner_id' => $member->id, 'due_date' => '2026-12-03']);
        Task::factory()->done()->create(['project_id' => $project->id, 'owner_id' => $member->id, 'due_date' => '2026-12-09']);
        Task::factory()->create(['project_id' => $project->id, 'owner_id' => $member->id, 'due_date' => '2026-11-25']);

        $this->artisan('notifications:deadlines')->assertSuccessful();
        $this->artisan('notifications:deadlines')->assertSuccessful();

        $types = fn (User $u) => $u->notifications()->pluck('type')->sort()->values()->all();
        $this->assertSame(['project_deadline', 'task_due', 'task_overdue'], $types($member));
        $this->assertSame(['project_deadline', 'project_overdue'], $types($owner));
        $this->assertSame([], $types($inactive));
        $this->assertSame(0, DatabaseNotification::query()->where('data->project_id', $late->id)->where('notifiable_id', $member->id)->count());

        // A moved deadline notifies again.
        $project->update(['deadline' => '2026-12-14']);
        $this->artisan('notifications:deadlines');
        $this->assertSame(2, $member->notifications()->where('type', 'project_deadline')->count());
    }

    public function test_category_switch_off_skips_the_recipient(): void
    {
        $user = $this->userWithRole('Staff');
        Preferences::update($user, ['categories' => ['action_items' => false]]);
        $project = Project::factory()->withStages()->create(['owner_id' => $user->id, 'deadline' => '2027-03-01']);
        Task::factory()->create(['project_id' => $project->id, 'owner_id' => $user->id, 'due_date' => '2026-12-09']);

        $this->artisan('notifications:deadlines');

        $this->assertSame(0, $user->notifications()->where('category', 'action_items')->count());
    }

    public function test_listing_uses_a_fixed_number_of_queries(): void
    {
        $user = $this->userWithRole('Admin');
        foreach (range(1, 15) as $i) {
            $project = Project::factory()->create(['owner_id' => $user->id]);
            $this->send($user, 'project_deadline', 'p:'.$i, ['project_id' => $project->id], NotificationCategory::ProjectDeadlines);
        }
        foreach (range(1, 5) as $i) {
            $record = AttendanceRecord::factory()->create(['verification' => LocationVerification::Outside]);
            $this->send($user, 'attendance_flagged', 'a:'.$i, ['attendance_id' => $record->id], NotificationCategory::Attendance);
        }
        $this->actingAs($user);

        DB::enableQueryLog();
        $this->getJson('/api/v1/notifications')->assertOk();
        $count = count(DB::getQueryLog());
        $this->assertLessThan(20, $count, "Listing ran {$count} queries");
    }
}
