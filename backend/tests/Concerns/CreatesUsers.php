<?php

namespace Tests\Concerns;

use App\Models\User;
use Database\Seeders\RoleSeeder;

trait CreatesUsers
{
    protected function userWithRole(string $role, bool $active = true): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['is_active' => $active]);
        $user->assignRole($role);

        return $user;
    }
}
