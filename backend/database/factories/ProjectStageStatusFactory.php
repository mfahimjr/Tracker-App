<?php

namespace Database\Factories;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\ProjectStageStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectStageStatus>
 */
class ProjectStageStatusFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'stage' => LifecycleStage::PocAgreement,
            'status' => StageStatus::NotSet,
        ];
    }
}
