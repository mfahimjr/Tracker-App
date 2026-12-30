<?php

namespace Tests\Feature;

use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Phase 2 completion, Requirements 22 to 24.
class InvitationAndPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(['is_active' => true, ...$attributes]);
        $user->assignRole($role);

        return $user;
    }

    /** Invite and capture the plain token from the queued email. */
    private function invite(User $manager, string $email = 'new@example.com', string $role = 'Staff'): array
    {
        Mail::fake();
        $id = $this->actingAs($manager)->postJson('/api/v1/invitations', ['email' => $email, 'name' => 'New Person', 'role' => $role])
            ->assertCreated()->json('data.id');
        $token = null;
        Mail::assertQueued(InvitationMail::class, function (InvitationMail $mail) use (&$token) {
            $token = $mail->token;

            return true;
        });
        $this->app['auth']->forgetGuards();

        return [$id, $token];
    }

    /** @return array<string, array{string, string, bool}> */
    public static function roleMatrix(): array
    {
        $cases = [];
        foreach (['CEO', 'Admin', 'Staff'] as $inviter) {
            foreach (['CEO', 'Admin', 'Staff'] as $requested) {
                $cases["{$inviter} invites {$requested}"] = [$inviter, $requested, $inviter !== 'Staff' && $requested !== 'CEO'];
            }
        }

        return $cases;
    }

    #[DataProvider('roleMatrix')]
    public function test_invitation_role_rules(string $inviterRole, string $requested, bool $allowed): void
    {
        Mail::fake();
        $inviter = $this->userWithRole($inviterRole);
        $res = $this->actingAs($inviter)->postJson('/api/v1/invitations', ['email' => 'x@example.com', 'name' => 'X', 'role' => $requested]);

        match (true) {
            $allowed => $res->assertCreated(),
            $inviterRole === 'Staff' => $res->assertForbidden(),
            default => $res->assertUnprocessable()->assertJsonValidationErrors(['role']),
        };
        $this->assertSame($allowed ? 1 : 0, Invitation::query()->count());
    }

    public function test_token_is_hashed_and_not_returned_and_duplicates_are_refused(): void
    {
        $admin = $this->userWithRole('Admin');
        [$id, $token] = $this->invite($admin);
        $invitation = Invitation::query()->findOrFail($id);

        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertGreaterThanOrEqual(43, strlen($token));
        $list = $this->actingAs($admin)->getJson('/api/v1/invitations')->assertOk()->json('data.0');
        $this->assertArrayNotHasKey('token_hash', $list);
        $this->assertSame('Pending', $list['status']);

        $this->actingAs($admin)->postJson('/api/v1/invitations', ['email' => 'NEW@example.com', 'name' => 'Again', 'role' => 'Staff'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->actingAs($admin)->postJson('/api/v1/invitations', ['email' => $admin->email, 'name' => ' ', 'role' => 'Staff'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'name']);
    }

    public function test_accept_creates_a_signed_in_user_once(): void
    {
        $admin = $this->userWithRole('Admin');
        [, $token] = $this->invite($admin);

        $this->getJson("/api/invitations/{$token}")->assertOk()->assertJsonPath('data.email', 'new@example.com');
        $this->postJson("/api/invitations/{$token}/accept", ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable();

        $this->postJson("/api/invitations/{$token}/accept", ['name' => 'Chosen Name', 'password' => 'good-password', 'password_confirmation' => 'good-password'])
            ->assertCreated()->assertJsonPath('data.name', 'Chosen Name')->assertJsonPath('data.role', 'Staff');
        $this->getJson('/api/me')->assertSuccessful()->assertJsonPath('data.email', 'new@example.com');

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/invitations/{$token}/accept", ['password' => 'good-password', 'password_confirmation' => 'good-password'])
            ->assertNotFound()->assertJsonPath('message', 'This invitation link is invalid or has expired.');
        $this->assertSame(1, User::query()->where('email', 'new@example.com')->count());
        $this->assertNotNull(User::query()->where('email', 'new@example.com')->first()->email_verified_at);
    }

    public function test_expiry_resend_and_revoke(): void
    {
        $admin = $this->userWithRole('Admin');
        [$id, $token] = $this->invite($admin);

        $this->travel(73)->hours();
        $this->getJson("/api/invitations/{$token}")->assertNotFound();
        $this->actingAs($admin)->getJson('/api/v1/invitations')->assertJsonPath('data.0.status', 'Expired');

        Mail::fake();
        $this->actingAs($admin)->postJson("/api/v1/invitations/{$id}/resend")->assertOk()->assertJsonPath('data.status', 'Pending');
        $newToken = null;
        Mail::assertQueued(InvitationMail::class, function (InvitationMail $m) use (&$newToken) {
            $newToken = $m->token;

            return true;
        });
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/invitations/{$token}")->assertNotFound();
        $this->getJson("/api/invitations/{$newToken}")->assertOk();

        $this->actingAs($admin)->postJson("/api/v1/invitations/{$id}/revoke")->assertOk()->assertJsonPath('data.status', 'Revoked');
        $this->actingAs($admin)->postJson("/api/v1/invitations/{$id}/revoke")->assertStatus(409);
        $this->actingAs($admin)->postJson("/api/v1/invitations/{$id}/resend")->assertStatus(409);
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/invitations/{$newToken}")->assertNotFound();
    }

    public function test_accept_conflicts_when_the_email_now_has_an_account(): void
    {
        $admin = $this->userWithRole('Admin');
        [, $token] = $this->invite($admin);
        User::factory()->create(['email' => 'new@example.com']);

        $this->postJson("/api/invitations/{$token}/accept", ['password' => 'good-password', 'password_confirmation' => 'good-password'])
            ->assertStatus(409);
    }

    public function test_forgot_password_response_is_identical_for_every_email(): void
    {
        Notification::fake();
        $active = $this->userWithRole('Staff');
        $inactive = $this->userWithRole('Staff', ['is_active' => false]);

        $bodies = collect([$active->email, $inactive->email, 'nobody@example.com'])
            ->map(fn (string $email) => $this->postJson('/api/forgot-password', ['email' => $email])->assertOk()->json());

        $this->assertCount(1, $bodies->unique());
        $this->assertSame('If an account exists for this email, we have sent a password reset link.', $bodies[0]['message']);
        Notification::assertSentTo($active, ResetPasswordNotification::class);
        Notification::assertNotSentTo($inactive, ResetPasswordNotification::class);
        $this->postJson('/api/forgot-password', ['email' => 'bad'])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_reset_password_works_once_and_expires(): void
    {
        $user = $this->userWithRole('Staff');
        $token = Password::broker()->createToken($user);
        $remember = $user->remember_token;

        $this->postJson('/api/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'x', 'password_confirmation' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->postJson('/api/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'reset-password1', 'password_confirmation' => 'reset-password1'])
            ->assertOk();
        $this->assertTrue(password_verify('reset-password1', $user->refresh()->password));
        $this->assertNotSame($remember, $user->remember_token);

        $this->postJson('/api/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'reset-password2', 'password_confirmation' => 'reset-password2'])
            ->assertUnprocessable()->assertJsonPath('errors.token.0', 'This password reset link is invalid or has expired.');

        $expired = Password::broker()->createToken($user);
        $this->travel(61)->minutes();
        $this->postJson('/api/reset-password', ['token' => $expired, 'email' => $user->email, 'password' => 'reset-password3', 'password_confirmation' => 'reset-password3'])
            ->assertUnprocessable()->assertJsonPath('errors.token.0', 'This password reset link is invalid or has expired.');
    }

    public function test_reset_link_points_at_the_frontend(): void
    {
        $user = $this->userWithRole('Staff');
        $mail = (new ResetPasswordNotification('tok123'))->toMail($user);

        $this->assertStringStartsWith(config('app.frontend_url').'/reset-password?token=tok123', $mail->actionUrl);
    }
}
