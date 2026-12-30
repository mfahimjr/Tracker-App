<?php

namespace Database\Factories;

use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => LeaveType::Annual,
            'period' => LeavePeriod::Full,
            'start_date' => '2030-03-04',
            'end_date' => '2030-03-05',
            'days' => 2,
            'reason' => fake()->sentence(),
            'status' => LeaveStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => LeaveStatus::Approved, 'decided_at' => now()]);
    }
}
