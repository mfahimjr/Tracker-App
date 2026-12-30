<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateFirstCeoCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_the_first_ceo_once(): void
    {
        $this->seed(RoleSeeder::class);

        $this->artisan('tracker:create-ceo', ['email' => ' Boss@Example.com ', 'name' => 'Boss'])
            ->expectsQuestion('Password (8 to 72 characters)', 'secret-pass')
            ->expectsQuestion('Confirm password', 'secret-pass')
            ->assertSuccessful();

        $ceo = User::query()->where('email', 'boss@example.com')->sole();
        $this->assertTrue($ceo->hasRole('CEO'));
        $this->assertTrue(password_verify('secret-pass', $ceo->password));

        $this->artisan('tracker:create-ceo', ['email' => 'two@example.com', 'name' => 'Two'])->assertFailed();
        $this->assertSame(1, User::query()->count());
    }

    public function test_rejects_a_weak_password(): void
    {
        $this->seed(RoleSeeder::class);

        $this->artisan('tracker:create-ceo', ['email' => 'boss@example.com', 'name' => 'Boss'])
            ->expectsQuestion('Password (8 to 72 characters)', 'short')
            ->expectsQuestion('Confirm password', 'short')
            ->assertFailed();

        $this->assertSame(0, User::query()->count());
    }
}
