<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

// Phase 2 completion, Requirements 1 to 4.
class ProfileApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role = 'Staff', array $attributes = []): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['is_active' => true, 'password' => 'old-password', ...$attributes]);
        $user->assignRole($role);

        return $user;
    }

    public function test_guests_are_rejected(): void
    {
        $this->patchJson('/api/v1/profile', ['name' => 'X'])->assertUnauthorized();
        $this->getJson('/api/v1/profile/preferences')->assertUnauthorized();
        $this->putJson('/api/v1/profile/password', [])->assertUnauthorized();
    }

    public function test_me_returns_preferences_and_abilities(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->getJson('/api/me')->assertOk()
            ->assertJsonPath('data.preferences.theme', 'system')
            ->assertJsonPath('data.preferences.lead_time', 60)
            ->assertJsonPath('data.abilities.create_project', false)
            ->assertJsonPath('data.abilities.remind_others', true)
            ->assertJsonPath('data.abilities.manage_invitations', false)
            ->assertJsonPath('data.abilities.create_reminder', true);
    }

    public function test_update_changes_only_name_and_phone_and_ignores_protected_fields(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->patchJson('/api/v1/profile', [
            'name' => '  New Name ', 'phone' => '+60 12-345 6789', 'role' => 'CEO', 'is_active' => false, 'password' => 'hacked123', 'id' => 999,
        ])->assertOk()->assertJsonPath('data.name', 'New Name')->assertJsonPath('data.role', 'Staff');

        $staff->refresh();
        $this->assertTrue($staff->is_active);
        $this->assertTrue(password_verify('old-password', $staff->password));
        $this->assertFalse($staff->hasRole('CEO'));
    }

    public function test_validation_messages_for_name_phone_and_email(): void
    {
        $staff = $this->userWithRole('Staff');
        $this->actingAs($staff)->patchJson('/api/v1/profile', ['name' => '   ', 'phone' => 'abc', 'email' => 'nope'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone', 'email']);
    }

    public function test_email_change_needs_current_password_and_is_case_insensitively_unique(): void
    {
        $staff = $this->userWithRole('Staff');
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($staff)->patchJson('/api/v1/profile', ['email' => 'new@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors(['current_password']);
        $this->actingAs($staff)->patchJson('/api/v1/profile', ['email' => 'TAKEN@Example.com', 'current_password' => 'old-password'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->actingAs($staff)->patchJson('/api/v1/profile', ['email' => ' New@Example.COM ', 'current_password' => 'old-password'])
            ->assertOk()->assertJsonPath('data.email', 'new@example.com');
        $this->assertTrue(Activity::query()->where('description', 'email changed')->where('causer_id', $staff->id)->exists());
    }

    public function test_photo_is_validated_stored_privately_replaced_and_removed(): void
    {
        Storage::fake('local');
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->post('/api/v1/profile/photo', ['photo' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['photo']);
        $this->actingAs($staff)->post('/api/v1/profile/photo', ['photo' => UploadedFile::fake()->image('big.jpg')->size(3000)], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->getJson('/api/v1/users/'.$staff->id.'/photo')->assertNotFound();

        $first = $this->actingAs($staff)->post('/api/v1/profile/photo', ['photo' => UploadedFile::fake()->image('me.png')], ['Accept' => 'application/json'])
            ->assertOk()->json('data.photo_url');
        $firstPath = $staff->refresh()->photo_path;
        Storage::disk('local')->assertExists($firstPath);
        $this->assertStringStartsWith('/api/v1/users/'.$staff->id.'/photo?v=', $first);
        $this->getJson('/api/v1/users/'.$staff->id.'/photo')->assertOk();

        $second = $this->actingAs($staff)->post('/api/v1/profile/photo', ['photo' => UploadedFile::fake()->image('me2.webp')], ['Accept' => 'application/json'])
            ->assertOk()->json('data.photo_url');
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($firstPath);

        $secondPath = $staff->refresh()->photo_path;
        $this->actingAs($staff)->deleteJson('/api/v1/profile/photo')->assertOk()->assertJsonPath('data.photo_url', null);
        Storage::disk('local')->assertMissing($secondPath);
    }

    public function test_password_change_rules_and_other_sessions_end(): void
    {
        $staff = $this->userWithRole('Staff');
        DB::table('sessions')->insert(['id' => 'other-session', 'user_id' => $staff->id, 'payload' => '', 'last_activity' => time()]);
        config(['session.driver' => 'database']);

        $this->actingAs($staff)->putJson('/api/v1/profile/password', ['current_password' => 'wrong', 'password' => 'new-password', 'password_confirmation' => 'new-password'])
            ->assertUnprocessable()->assertJsonValidationErrors(['current_password']);
        $this->actingAs($staff)->putJson('/api/v1/profile/password', ['current_password' => 'old-password', 'password' => 'old-password', 'password_confirmation' => 'old-password'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->actingAs($staff)->putJson('/api/v1/profile/password', ['current_password' => 'old-password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);

        $token = $staff->refresh()->remember_token;
        $this->actingAs($staff)->putJson('/api/v1/profile/password', ['current_password' => 'old-password', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
            ->assertNoContent();

        $staff->refresh();
        $this->assertTrue(password_verify('brand-new-pass', $staff->password));
        $this->assertNotSame($token, $staff->remember_token);
        $this->assertFalse(DB::table('sessions')->where('id', 'other-session')->exists());
        $log = Activity::query()->where('description', 'password changed')->firstOrFail();
        $this->assertStringNotContainsString('brand-new-pass', json_encode($log->properties));
    }

    public function test_preferences_round_trip_and_validation(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->patchJson('/api/v1/profile/preferences', [
            'theme' => 'dark', 'lead_time' => 1440, 'channels' => ['email' => false], 'categories' => ['leave' => false],
        ])->assertOk()
            ->assertJsonPath('data.theme', 'dark')
            ->assertJsonPath('data.lead_time', 1440)
            ->assertJsonPath('data.channels.email', false)
            ->assertJsonPath('data.channels.in_app', true)
            ->assertJsonPath('data.categories.leave', false)
            ->assertJsonPath('data.categories.reminders', true);

        $this->actingAs($staff)->getJson('/api/v1/profile/preferences')->assertOk()->assertJsonPath('data.theme', 'dark');

        $this->actingAs($staff)->patchJson('/api/v1/profile/preferences', ['theme' => 'pink', 'lead_time' => 5, 'categories' => ['payroll' => true]])
            ->assertUnprocessable()->assertJsonValidationErrors(['theme', 'lead_time', 'categories']);
    }
}
