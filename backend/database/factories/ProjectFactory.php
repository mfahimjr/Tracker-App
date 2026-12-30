<?php

namespace Database\Factories;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\ProjectStageStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-3 months', '+1 month');

        return [
            'name' => fake()->unique()->words(3, true),
            'client_name' => fake()->company(),
            'description' => fake()->sentence(),
            'owner_id' => User::factory(),
            'start_date' => $start->format('Y-m-d'),
            'deadline' => (clone $start)->modify('+'.fake()->numberBetween(30, 180).' days')->format('Y-m-d'),
        ];
    }

    /** Create the ten stage rows with the given status, or per-stage statuses. */
    public function withStages(StageStatus|array $statuses = StageStatus::NotSet): static
    {
        return $this->afterCreating(function (Project $project) use ($statuses) {
            foreach (LifecycleStage::ordered() as $stage) {
                $status = is_array($statuses) ? ($statuses[$stage->value] ?? StageStatus::NotSet) : $statuses;
                ProjectStageStatus::create([
                    'project_id' => $project->id,
                    'stage' => $stage,
                    'status' => $status,
                ]);
            }
        });
    }
}
