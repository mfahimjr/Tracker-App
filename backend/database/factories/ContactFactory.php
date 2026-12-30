<?php

namespace Database\Factories;

use App\Enums\ContactGroup;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    public function definition(): array
    {
        return [
            'group' => ContactGroup::Client,
            'name' => fake()->name(),
            'designation' => fake()->jobTitle(),
            'organisation' => fake()->company(),
            'email' => fake()->unique()->userName().'@example.com',
            'phone' => '+60 00-000 0000',
        ];
    }
}
