<?php

namespace Tests\Feature;

use App\Jobs\ProcessReminder;
use App\Mail\ReminderMail;
use App\Models\Reminder;
use App\Models\User;
use App\Support\Preferences;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Phase 2 completion, Requirements 8 to 10 and 17.
class ReminderApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-09 02:00:00', 'UTC'));
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(['is_active' => true, ...$attributes]);
        $user->assignRole($role);

        return $user;
    }

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/v1/reminders')->assertUnauthorized();
        $this->postJson('/api/v1/reminders', [])->assertUnauthorized();
    }

    public function test_remind_at_round_trips_through_the_display_timezone(): void
    {
        $staff = $this->userWithRole('Staff');

        $res = $this->actingAs($staff)->postJson('/api/v1/reminders', [
            'text' => 'Call client', 'recipient_id' => $staff->id, 'remind_at' => '2026-12-10T09:30', 'send_email' => true,
        ])->assertCreated()->assertJsonPath('data.status', 'Scheduled')->assertJsonPath('data.can_edit', true);

        // 09:30 in Kuala Lumpur is 01:30 UTC.
        $this->assertSame('2026-12-10T01:30:00Z', $res->json('data.remind_at'));
        $this->assertSame('2026-12-10T09:30', CarbonImmutable::parse($res->json('data.remind_at'))->setTimezone('Asia/Kuala_Lumpur')->format('Y-m-d\TH:i'));
    }

    public function test_validation(): void
    {
        $staff = $this->userWithRole('Staff');
        $inactive = $this->userWithRole('Staff', ['is_active' => false]);

        $this->actingAs($staff)->postJson('/api/v1/reminders', ['text' => '  ', 'recipient_id' => $inactive->id, 'remind_at' => '2026-12-08T09:00'])
            ->assertUnprocessable()->assertJsonValidationErrors(['text', 'recipient_id', 'remind_at']);
        $this->actingAs($staff)->postJson('/api/v1/reminders', ['text' => str_repeat('a', 501), 'recipient_id' => $staff->id, 'remind_at' => '10/12/2026'])
            ->assertUnprocessable()->assertJsonValidationErrors(['text', 'remind_at']);
    }

    public function test_staff_and_managers_may_remind_colleagues(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $payload = ['text' => 'Hi', 'remind_at' => '2026-12-12T10:00'];

        $this->actingAs($staff)->postJson('/api/v1/reminders', $payload + ['recipient_id' => $admin->id])->assertCreated();
        $this->actingAs($admin)->postJson('/api/v1/reminders', $payload + ['recipient_id' => $staff->id])->assertCreated();
        $this->actingAs($staff)->getJson('/api/me')->assertJsonPath('data.abilities.remind_others', true);
    }

    public function test_only_the_creator_edits_and_deletes_and_sent_reminders_are_locked(): void
    {
        $admin = $this->userWithRole('Admin');
        $staff = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');
        $reminder = Reminder::factory()->create(['creator_id' => $admin->id, 'recipient_id' => $staff->id]);

        $this->actingAs($staff)->getJson('/api/v1/reminders/'.$reminder->id)->assertOk()->assertJsonPath('data.can_edit', false);
        $this->actingAs($other)->getJson('/api/v1/reminders/'.$reminder->id)->assertForbidden();
        $this->actingAs($staff)->patchJson('/api/v1/reminders/'.$reminder->id, ['text' => 'x'])->assertForbidden();
        $this->actingAs($staff)->deleteJson('/api/v1/reminders/'.$reminder->id)->assertForbidden();

        $this->actingAs($admin)->patchJson('/api/v1/reminders/'.$reminder->id, ['text' => 'Updated'])->assertOk()->assertJsonPath('data.text', 'Updated');

        $sent = Reminder::factory()->sent()->create(['creator_id' => $admin->id, 'recipient_id' => $admin->id]);
        $this->actingAs($admin)->patchJson('/api/v1/reminders/'.$sent->id, ['text' => 'x'])->assertStatus(409);
        $this->actingAs($admin)->deleteJson('/api/v1/reminders/'.$sent->id)->assertNoContent();
    }

    public function test_list_shows_own_reminders_scheduled_first_then_sent_and_filters(): void
    {
        $me = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');
        $later = Reminder::factory()->create(['creator_id' => $me->id, 'recipient_id' => $me->id, 'remind_at' => now()->addDays(5)]);
        $sooner = Reminder::factory()->create(['creator_id' => $me->id, 'recipient_id' => $me->id, 'remind_at' => now()->addDay()]);
        $sentOld = Reminder::factory()->create(['creator_id' => $me->id, 'recipient_id' => $me->id, 'remind_at' => now()->subDays(5), 'sent_at' => now()->subDays(5)]);
        $sentNew = Reminder::factory()->create(['creator_id' => $me->id, 'recipient_id' => $me->id, 'remind_at' => now()->subDay(), 'sent_at' => now()->subDay()]);
        Reminder::factory()->create(['creator_id' => $other->id, 'recipient_id' => $other->id]);

        $ids = collect($this->actingAs($me)->getJson('/api/v1/reminders')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$sooner->id, $later->id, $sentNew->id, $sentOld->id], $ids);

        $this->assertCount(2, $this->actingAs($me)->getJson('/api/v1/reminders?status=Sent')->json('data'));
        $this->actingAs($me)->getJson('/api/v1/reminders?status=Nope')->assertUnprocessable();
        $this->actingAs($me)->getJson('/api/v1/reminders?per_page=101')->assertUnprocessable();
    }

    /** @return array<string, array{int, int, bool}> */
    public static function leadTimes(): array
    {
        // [lead minutes, minutes until remind_at, delivered now?]
        return [
            'at due time, not yet' => [0, 1, false],
            'at due time, due' => [0, 0, true],
            '1 hour before, due' => [60, 60, true],
            '1 hour before, not yet' => [60, 61, false],
            '1 day before, due' => [1440, 1440, true],
            '1 day before, not yet' => [1440, 1441, false],
        ];
    }

    #[DataProvider('leadTimes')]
    public function test_delivery_time_follows_the_recipient_lead_time(int $lead, int $minutesAhead, bool $delivered): void
    {
        $user = $this->userWithRole('Staff');
        Preferences::update($user, ['lead_time' => $lead]);
        $reminder = Reminder::factory()->create(['creator_id' => $user->id, 'recipient_id' => $user->id, 'remind_at' => now()->addMinutes($minutesAhead), 'send_email' => false]);

        $this->artisan('reminders:dispatch')->assertSuccessful();

        $this->assertSame($delivered, $reminder->refresh()->sent_at !== null);
        $this->assertSame($delivered ? 1 : 0, $user->notifications()->count());
    }

    public function test_delivery_is_idempotent_and_emails_once(): void
    {
        Mail::fake();
        $user = $this->userWithRole('Staff');
        $reminder = Reminder::factory()->create(['creator_id' => $user->id, 'recipient_id' => $user->id, 'remind_at' => now(), 'send_email' => true]);

        $this->artisan('reminders:dispatch');
        $sentAt = $reminder->refresh()->sent_at;
        $this->travel(5)->minutes();
        $this->artisan('reminders:dispatch');
        (new ProcessReminder($reminder->id))->handle();

        $this->assertEquals($sentAt, $reminder->refresh()->sent_at);
        $this->assertSame(1, DatabaseNotification::query()->where('type', 'reminder')->count());
        $this->assertSame('reminders', DatabaseNotification::query()->first()->category);
        Mail::assertQueued(ReminderMail::class, 1);
    }

    public function test_inactive_recipients_and_switches_suppress_delivery(): void
    {
        Mail::fake();
        $creator = $this->userWithRole('Admin');
        $inactive = $this->userWithRole('Staff');
        $noInApp = $this->userWithRole('Staff');
        $noEmail = $this->userWithRole('Staff');
        $noCategory = $this->userWithRole('Staff');
        Preferences::update($noInApp, ['channels' => ['in_app' => false]]);
        Preferences::update($noEmail, ['channels' => ['email' => false]]);
        Preferences::update($noCategory, ['categories' => ['reminders' => false]]);

        $reminders = collect([$inactive, $noInApp, $noEmail, $noCategory])->map(fn (User $u) => Reminder::factory()->create([
            'creator_id' => $creator->id, 'recipient_id' => $u->id, 'remind_at' => now(), 'send_email' => true,
        ]));
        $inactive->update(['is_active' => false]);

        $this->artisan('reminders:dispatch');

        $this->assertTrue($reminders->every(fn (Reminder $r) => $r->refresh()->sent_at !== null));
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(0, $noInApp->notifications()->count());
        $this->assertSame(1, $noEmail->notifications()->count());
        $this->assertSame(0, $noCategory->notifications()->count());
        Mail::assertQueued(ReminderMail::class, fn (ReminderMail $m) => $m->hasTo($noInApp->email));
        Mail::assertNotQueued(ReminderMail::class, fn (ReminderMail $m) => $m->hasTo($noEmail->email) || $m->hasTo($noCategory->email) || $m->hasTo($inactive->email));
    }

    public function test_scheduler_registers_dispatcher_and_deadline_check_without_overlap(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy(fn ($e) => trim(str($e->command)->after('artisan')->replace(["'", '"'], '')));

        $this->assertSame('* * * * *', $events['reminders:dispatch']->expression);
        $this->assertTrue($events['reminders:dispatch']->withoutOverlapping);
        $this->assertSame('0 * * * *', $events['notifications:deadlines']->expression);
        $this->assertTrue($events['notifications:deadlines']->withoutOverlapping);
    }

    public function test_calendar_returns_each_own_reminder_once_with_local_time(): void
    {
        $me = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');
        $mine = Reminder::factory()->create(['creator_id' => $me->id, 'recipient_id' => $me->id, 'remind_at' => '2026-12-10 16:30:00']);
        Reminder::factory()->create(['creator_id' => $other->id, 'recipient_id' => $other->id, 'remind_at' => '2026-12-10 03:00:00']);

        $events = collect($this->actingAs($me)->getJson('/api/v1/calendar?from=2026-12-01&to=2026-12-31')->assertOk()->json('data'))
            ->where('type', 'reminder')->values();

        $this->assertCount(1, $events);
        // 16:30 UTC is 00:30 the next day in Kuala Lumpur.
        $this->assertSame(['2026-12-11', '00:30', $mine->id], [$events[0]['date'], $events[0]['time'], $events[0]['reminder_id']]);
    }
}
