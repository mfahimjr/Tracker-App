<?php

namespace Tests\Feature;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_code_is_generated_on_create(): void
    {
        $project = Project::factory()->create();

        $this->assertSame(sprintf('PRJ-%04d', $project->id), $project->code);
        $this->assertSame($project->code, $project->fresh()->code);
    }

    public function test_derived_status_scopes_and_stage_filter(): void
    {
        $done = Project::factory()->withStages(StageStatus::Complete)->create();
        // Fixed future deadlines so the random factory date can't make these overdue.
        $hold = Project::factory()->withStages([StageStatus::Complete, StageStatus::OnHold])
            ->create(['deadline' => now()->addDays(30)->toDateString()]);
        $upcoming = Project::factory()->withStages(StageStatus::NotStarted)
            ->create(['deadline' => now()->addDays(30)->toDateString()]);
        $overdue = Project::factory()->withStages([StageStatus::InProgress])
            ->create(['deadline' => now()->subDays(3)->toDateString()]);
        $ongoing = Project::factory()->withStages([
            StageStatus::Complete, StageStatus::Complete, StageStatus::InProgress,
        ])->create(['deadline' => now()->addDays(30)->toDateString()]);

        $ids = fn ($q) => $q->pluck('id')->sort()->values()->all();

        $this->assertSame([$done->id], $ids(Project::completed()));
        $this->assertSame([$hold->id], $ids(Project::onHold()));
        $this->assertSame([$upcoming->id], $ids(Project::upcoming()));
        $this->assertSame([$overdue->id], $ids(Project::overdue()));
        $this->assertSame([$overdue->id, $ongoing->id], $ids(Project::ongoing()));
        $this->assertSame([$ongoing->id], $ids(Project::atStage(LifecycleStage::RequirementMapping)));
        $this->assertSame([$upcoming->id, $overdue->id], $ids(Project::atStage(LifecycleStage::PocAgreement)));
    }

    public function test_search_and_visibility(): void
    {
        $this->seed(RoleSeeder::class);
        $staff = User::factory()->create()->assignRole('Staff');
        $ceo = User::factory()->create()->assignRole('CEO');
        $mine = Project::factory()->create(['name' => 'Alpha Portal', 'owner_id' => $staff->id]);
        $member = Project::factory()->create(['client_name' => 'Zeta Corp']);
        $member->members()->attach($staff);
        Project::factory()->create();

        $this->assertSame([$mine->id], Project::search('alpha')->pluck('id')->all());
        $this->assertSame([$member->id], Project::search('ZETA')->pluck('id')->all());
        $this->assertCount(2, Project::visibleTo($staff)->get());
        $this->assertCount(3, Project::visibleTo($ceo)->get());
    }
}
