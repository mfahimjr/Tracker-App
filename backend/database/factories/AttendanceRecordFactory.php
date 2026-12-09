<?php

namespace Database\Factories;

use App\Enums\LocationVerification;
use App\Enums\WorkPlace;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
{
    public function definition(): array
    {
        $in = now()->subHours(9);

        return [
            'user_id' => User::factory(),
            'place' => WorkPlace::Office,
            'clock_in_at' => $in,
            'clock_out_at' => $in->copy()->addHours(8),
            'latitude' => 3.139,
            'longitude' => 101.6869,
            'accuracy_m' => 15,
            'verification' => LocationVerification::Verified,
        ];
    }

    public function open(): static
    {
        return $this->state(fn () => ['clock_out_at' => null]);
    }
}
