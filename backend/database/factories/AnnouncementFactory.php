<?php

namespace Database\Factories;

use App\Enums\AnnouncementStatus;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Announcement>
 */
class AnnouncementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'author_id' => User::factory(),
            'status' => AnnouncementStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => AnnouncementStatus::Approved, 'decided_at' => now()]);
    }
}
