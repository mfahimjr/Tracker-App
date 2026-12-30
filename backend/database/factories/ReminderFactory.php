<?php

namespace Database\Factories;

use App\Models\Reminder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reminder>
 */
class ReminderFactory extends Factory
{
    public function definition(): array
    {
        $creator = User::factory();

        return [
            'creator_id' => $creator,
            'recipient_id' => $creator,
            'text' => fake()->sentence(5),
            'remind_at' => now()->addDays(fake()->numberBetween(1, 20))->startOfMinute(),
            'send_email' => fake()->boolean(),
            'sent_at' => null,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn () => [
            'remind_at' => now()->subDay()->startOfMinute(),
            'sent_at' => now()->subDay()->addMinute(),
        ]);
    }
}
