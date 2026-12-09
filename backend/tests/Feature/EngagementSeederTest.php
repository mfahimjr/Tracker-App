<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\Reminder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EngagementSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

// Phase 2 completion, Requirement 29, with the decided counts of 15 reminders and 15 notifications.
class EngagementSeederTest extends TestCase
{
    use DatabaseMigrations;

    private function seedAll(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-09 02:00:00', 'UTC'));
        $this->seed(DatabaseSeeder::class);
    }

    /** @return array<int, array<string, mixed>> */
    private function snapshot(): array
    {
        return [
            Reminder::query()->orderBy('id')->get(['creator_id', 'recipient_id', 'text', 'remind_at', 'send_email', 'sent_at'])->toArray(),
            DatabaseNotification::query()->whereNotNull('category')->where('category', '!=', 'leave')->orderBy('created_at')->orderBy('idempotency_key')
                ->get(['type', 'category', 'idempotency_key', 'notifiable_id', 'read_at', 'created_at'])->toArray(),
            Invitation::query()->orderBy('id')->get(['email', 'name', 'role', 'sent_at', 'expires_at'])->toArray(),
        ];
    }

    public function test_counts_and_rules(): void
    {
        $this->seedAll();
        $now = now();

        $this->assertSame(EngagementSeeder::REMINDERS, Reminder::query()->count());
        $sent = Reminder::query()->whereNotNull('sent_at')->count();
        $this->assertGreaterThanOrEqual(5, $sent);
        $this->assertSame(3, Reminder::query()->whereNull('sent_at')->whereBetween('remind_at', [$now, $now->copy()->addDay()])->count());
        $this->assertSame(2, Reminder::query()->distinct()->count('send_email'));

        foreach (Reminder::query()->with('creator')->get() as $reminder) {
            if ($reminder->creator->hasRole('Staff')) {
                $this->assertSame($reminder->creator_id, $reminder->recipient_id);
            }
            $deliveryTime = $reminder->remind_at->subHour();
            $this->assertSame($deliveryTime->lessThan($now), $reminder->sent_at !== null);
        }

        $this->assertSame(EngagementSeeder::NOTIFICATIONS, DatabaseNotification::query()->whereIn('category', ['reminders', 'announcements'])->count());
        foreach (['CEO', 'Admin', 'Staff'] as $role) {
            $first = User::role($role)->orderBy('id')->first();
            $this->assertGreaterThan(0, $first->unreadNotifications()->count(), "{$role} has unread notifications");
        }
        $this->assertSame(0, DatabaseNotification::query()->whereNull('read_at')->where('created_at', '<', $now->copy()->subDays(3))->count());

        $statuses = Invitation::query()->get()->map(fn (Invitation $i) => $i->status()->value)->countBy()->all();
        $this->assertSame(['Expired' => 1, 'Pending' => 3], collect($statuses)->sortKeys()->all());
    }

    public function test_is_deterministic_and_dispatchers_add_no_duplicates(): void
    {
        $this->seedAll();
        $first = $this->snapshot();

        $this->artisan('reminders:dispatch');
        $this->artisan('notifications:deadlines');
        $reminderNotifications = DatabaseNotification::query()->where('type', 'reminder')->count();
        $this->assertSame(Reminder::query()->whereNotNull('sent_at')->count(), $reminderNotifications);

        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->seedAll();

        $this->assertEquals(
            array_map(fn ($rows) => array_map(fn ($r) => array_diff_key($r, ['notifiable_id' => 1]), $rows), $first),
            array_map(fn ($rows) => array_map(fn ($r) => array_diff_key($r, ['notifiable_id' => 1]), $rows), $this->snapshot()),
        );
    }

    public function test_reseeding_adds_nothing(): void
    {
        $this->seedAll();
        $counts = [Reminder::query()->count(), DatabaseNotification::query()->count(), Invitation::query()->count()];

        $this->seed(EngagementSeeder::class);

        $this->assertSame($counts, [Reminder::query()->count(), DatabaseNotification::query()->count(), Invitation::query()->count()]);
    }
}
