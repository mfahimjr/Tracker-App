<?php

namespace Database\Factories;

use App\Enums\TaskPriority;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'text' => fake()->sentence(4),
            'owner_id' => User::factory(),
            'due_date' => fake()->dateTimeBetween('-1 month', '+2 months')->format('Y-m-d'),
            'priority' => fake()->randomElement(TaskPriority::cases()),
            'completed_at' => null,
        ];
    }

    public function done(): static
    {
        return $this->state(fn () => ['completed_at' => now()]);
    }
}
