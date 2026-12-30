<?php

namespace Database\Factories;

use App\Models\Folder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Folder>
 */
class FolderFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->unique()->words(2, true)];
    }

    public function inside(Folder $parent): static
    {
        return $this->state(fn () => ['parent_id' => $parent->id]);
    }

    public function managersOnly(): static
    {
        return $this->state(fn () => ['managers_only' => true]);
    }
}
