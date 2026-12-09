<?php

namespace Database\Factories;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'date' => now()->subDays(fake()->numberBetween(0, 30))->toDateString(),
            'type' => TransactionType::Expense,
            'category' => 'Software',
            'description' => fake()->sentence(3),
            'amount_sen' => fake()->numberBetween(10, 2000) * 100,
            'currency' => 'MYR',
            'status' => TransactionStatus::Completed,
            'reconciled' => false,
        ];
    }

    public function income(): static
    {
        return $this->state(fn () => ['type' => TransactionType::Income, 'category' => 'Other income']);
    }
}
