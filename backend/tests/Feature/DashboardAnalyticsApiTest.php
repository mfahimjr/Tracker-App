<?php

namespace Tests\Feature;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\Task;
use App\Support\DashboardCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

// tracker-2-phase2-extras, requirement 6.
class DashboardAnalyticsApiTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/dashboard/analytics')->assertUnauthorized();
    }

    public function test_range_defaults_to_90d_and_other_values_return_422(): void
    {
        $admin = $this->userWithRole('Admin');

        $this->actingAs($admin)->getJson('/api/v1/dashboard/analytics')->assertOk()->assertJsonPath('data.range', '90d');
        foreach (['30d', '90d', '12m'] as $range) {
            $this->actingAs($admin)->getJson("/api/v1/dashboard/analytics?range=$range")->assertOk()->assertJsonPath('data.range', $range);
        }
        foreach (['7d', '1y', 'abc', '90D'] as $range) {
            $this->actingAs($admin)->getJson('/api/v1/dashboard/analytics?range='.$range)->assertUnprocessable()->assertJsonValidationErrors('range');
        }
    }

    public function test_series_shape_and_arithmetic_for_a_manager(): void
    {
        Carbon::setTestNow('2026-12-15 10:00:00');
        $admin = $this->userWithRole('Admin');
        $owner = $this->userWithRole('Staff');
        $complete = array_fill(0, 10, StageStatus::Complete);

        $onTime = Project::factory()->withStages($complete)->create(['deadline' => '2026-12-31']);
        $late = Project::factory()->withStages($complete)->create(['deadline' => '2026-11-01']);
        $running = Project::factory()->withStages([0 => StageStatus::Complete, 1 => StageStatus::InProgress, 2 => StageStatus::NotStarted])->create();
        Task::factory()->done()->count(2)->create(['project_id' => $running->id, 'completed_at' => '2026-12-14 03:00:00']);
        Task::factory()->count(3)->create(['project_id' => $running->id, 'owner_id' => $owner->id, 'due_date' => '2026-12-01']);
        Task::factory()->create(['project_id' => $running->id, 'owner_id' => $owner->id, 'due_date' => '2026-12-30']);

        $data = $this->actingAs($admin)->getJson('/api/v1/dashboard/analytics?range=90d')->assertOk()->json('data');

        $this->assertEquals(50.0, $data['on_time_rate']);
        $this->assertSame(2, collect($data['projects_completed'])->firstWhere('month', '2026-12')['count']);
        $this->assertSame(['2026-09', '2026-10', '2026-11', '2026-12'], collect($data['projects_completed'])->pluck('month')->slice(-4)->values()->all());
        $this->assertSame(2, collect($data['tasks_completed'])->firstWhere('week_start', '2026-12-14')['count']);
        $this->assertCount(10, $data['stage_bottlenecks']);
        $this->assertSame(['stage' => 'Fact Finding', 'count' => 1], $data['stage_bottlenecks'][1]);
        $this->assertSame([['user_id' => $owner->id, 'name' => $owner->name, 'open' => 4, 'overdue' => 3]], collect($data['workload'])->where('user_id', $owner->id)->values()->all());
        $this->assertNotNull($onTime);
        $this->assertNotNull($late);
    }

    public function test_on_time_rate_is_null_when_nothing_completed(): void
    {
        $admin = $this->userWithRole('Admin');
        Project::factory()->withStages(StageStatus::InProgress)->create();

        $this->actingAs($admin)->getJson('/api/v1/dashboard/analytics')->assertOk()->assertJsonPath('data.on_time_rate', null);
    }

    public function test_dates_are_counted_in_the_display_timezone(): void
    {
        // 2026-12-14 17:30 UTC is 2026-12-15 01:30 in Kuala Lumpur, so it lands in the week of Monday 14 Dec, month 2026-12.
        Carbon::setTestNow('2026-12-16 00:00:00');
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->create();
        Task::factory()->create(['project_id' => $project->id, 'completed_at' => '2026-11-30 17:30:00']);

        $weeks = collect($this->actingAs($admin)->getJson('/api/v1/dashboard/analytics?range=30d')->json('data.tasks_completed'));

        // 2026-11-30 17:30 UTC is 2026-12-01 01:30 in Kuala Lumpur: the week starting Monday 30 Nov.
        $this->assertSame(1, $weeks->firstWhere('week_start', '2026-11-30')['count']);
    }

    public function test_staff_see_only_their_projects_and_only_their_own_workload(): void
    {
        $staff = $this->userWithRole('Staff');
        $colleague = $this->userWithRole('Staff');
        $mine = Project::factory()->withStages(StageStatus::InProgress)->create(['owner_id' => $staff->id]);
        $shared = Project::factory()->withStages(StageStatus::InProgress)->create();
        $shared->members()->attach($staff->id);
        $hidden = Project::factory()->withStages(StageStatus::InProgress)->create();
        Task::factory()->create(['project_id' => $mine->id, 'owner_id' => $staff->id]);
        Task::factory()->create(['project_id' => $shared->id, 'owner_id' => $colleague->id]);
        Task::factory()->create(['project_id' => $hidden->id, 'owner_id' => $staff->id]);

        $data = $this->actingAs($staff)->getJson('/api/v1/dashboard/analytics')->assertOk()->json('data');

        $this->assertSame(2, array_sum(array_column($data['stage_bottlenecks'], 'count')));
        $this->assertSame([$staff->id], array_column($data['workload'], 'user_id'));
        $this->assertSame(1, $data['workload'][0]['open']);
    }

    public function test_result_is_cached_per_user_and_range_and_invalidated_by_changes(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->withStages(StageStatus::InProgress)->create();
        $count = fn () => array_sum(array_column($this->actingAs($admin)->getJson('/api/v1/dashboard/analytics')->json('data.stage_bottlenecks'), 'count'));

        $this->assertSame(1, $count());
        $this->assertTrue(Cache::has(DashboardCache::analyticsKey($admin, '90d')));
        $this->assertFalse(Cache::has(DashboardCache::analyticsKey($admin, '30d')));

        // A write through the model flushes the cache version, so the next request recomputes.
        Project::factory()->withStages(StageStatus::InProgress)->create();
        $this->assertSame(2, $count());
        Task::factory()->create(['project_id' => $project->id]);
        $this->assertFalse(Cache::has(DashboardCache::analyticsKey($admin, '90d')));
    }
}
