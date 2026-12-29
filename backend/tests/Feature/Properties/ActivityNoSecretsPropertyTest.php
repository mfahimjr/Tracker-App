<?php

namespace Tests\Feature\Properties;

use App\Models\Project;
use App\Models\ProjectStageStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ActivityNoSecretsPropertyTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    /**
     * Feature: tracker-2-phase2-extras, Property 7: Activity records no secrets
     *
     * For any change to a logged model, the stored properties contain only allow-listed attribute names.
     *
     * Validates: Requirements 4.1, 4.2
     */
    public function test_stored_properties_only_hold_allow_listed_attribute_names(): void
    {
        mt_srand(20261211);
        $this->actingAs($this->userWithRole('Admin'));
        $project = Project::factory()->withStages()->create();
        $task = Task::factory()->create(['project_id' => $project->id]);

        for ($i = 0; $i < 20; $i++) {
            match (mt_rand(0, 3)) {
                0 => $project->update(['name' => "N$i", 'description' => "secret-description-$i", 'owner_id' => User::factory()->create()->id]),
                1 => $task->update(['text' => "T$i", 'description' => "secret-body-$i", 'completed_at' => mt_rand(0, 1) ? now() : null]),
                2 => ProjectStageStatus::where('project_id', $project->id)->where('stage', mt_rand(0, 9))->first()?->update(['status' => ['In progress', 'Complete', 'On hold'][mt_rand(0, 2)]]),
                default => Task::factory()->create(['project_id' => $project->id])->delete(),
            };
        }

        $allowed = [
            Project::class => Project::LOGGED_ATTRIBUTES,
            Task::class => Task::LOGGED_ATTRIBUTES,
            ProjectStageStatus::class => ProjectStageStatus::LOGGED_ATTRIBUTES,
        ];
        $rows = Activity::where('log_name', 'project.'.$project->id)->get();
        $this->assertGreaterThan(10, $rows->count());
        foreach ($rows as $row) {
            foreach (['attributes', 'old'] as $bag) {
                $names = array_keys($row->attribute_changes[$bag] ?? []);
                $this->assertSame([], array_diff($names, $allowed[$row->subject_type]), "Unlisted attribute stored for {$row->subject_type}");
            }
            $this->assertStringNotContainsString('secret-', json_encode($row->attribute_changes));
        }
    }
}
