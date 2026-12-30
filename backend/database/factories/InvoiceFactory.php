<?php

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A totals-only invoice with no lines. Tests that need lines go through the API.
 *
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    public function definition(): array
    {
        $total = fake()->numberBetween(100, 5000) * 100;

        return [
            'client_name' => fake()->company(),
            'issue_date' => now()->subDays(10)->toDateString(),
            'due_date' => now()->addDays(20)->toDateString(),
            'status' => InvoiceStatus::Sent,
            'subtotal_sen' => $total,
            'total_sen' => $total,
            'paid_sen' => 0,
            'sent_at' => now()->subDays(10),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => InvoiceStatus::Draft, 'sent_at' => null]);
    }

    public function overdue(): static
    {
        return $this->state(fn () => ['issue_date' => now()->subDays(40)->toDateString(), 'due_date' => now()->subDays(3)->toDateString()]);
    }
}
