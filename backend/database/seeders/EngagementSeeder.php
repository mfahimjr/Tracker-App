<?php

namespace Database\Seeders;

use App\Enums\AnnouncementStatus;
use App\Enums\NotificationCategory;
use App\Models\Announcement;
use App\Models\Invitation;
use App\Models\Reminder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Deterministic synthetic reminders, notifications and invitations (spec 29). Runs after
 * DemoSeeder and OperationsSeeder and reads only the seeded example.com users and records.
 * Counts follow the decision of 8 December 2026: 15 reminders and 15 notifications.
 */
class EngagementSeeder extends Seeder
{
    public const SEED = 20260303;

    public const REMINDERS = 15;

    public const NOTIFICATIONS = 15;

    private const TEXTS = [
        'Send the weekly status update to the client',
        'Review the Fact Finding notes before the workshop',
        'Prepare the CFA paper draft',
        'Confirm Lunch&Learn venue booking',
        'Check the UAT feedback log',
        'Follow up on the signed proposal',
        'Book the Go-Live war room',
        'Renew the demo cloud workspace',
        'Collect timesheets for the month',
        'Update the risk register',
        'Call the partner about training slots',
        'Share the solutioning deck with the team',
        'Prepare the steering committee agenda',
        'File the travel claim',
        'Back up the project documents',
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }
        // Seed once: a database seeded before this spec gains the records, a reseeded one keeps them.
        if (Reminder::query()->exists() || Invitation::query()->exists()) {
            return;
        }
        $users = User::query()->where('email', 'like', '%@example.com')->where('is_active', true)->orderBy('id')->get()->values();
        if ($users->isEmpty()) {
            return;
        }

        $rng = new Randomizer(new Mt19937(self::SEED));
        $now = CarbonImmutable::now('UTC')->startOfMinute();

        DB::transaction(function () use ($rng, $users, $now) {
            $this->seedReminders($rng, $users, $now);
            $this->seedAnnouncementNotifications($users, $now);
            $this->seedInvitations($users, $now);
        });
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function seedReminders(Randomizer $rng, $users, CarbonImmutable $now): void
    {
        $leadTime = 60; // seeded users keep the default Lead_Time

        // The first CEO, Admin and Staff each get a Sent Reminder from the last 3 days (spec 29.5).
        $featured = collect(['CEO', 'Admin', 'Staff'])
            ->map(fn (string $role) => $users->first(fn (User $u) => $u->hasRole($role)))->filter()->values();

        for ($i = 0; $i < self::REMINDERS; $i++) {
            if ($i < $featured->count()) {
                $creator = $featured[$i];
                $recipient = $creator;
                $remindAt = $now->subHours(6 + 20 * $i);
            } else {
                $creator = $users[$rng->getInt(0, $users->count() - 1)];
                // Staff remind only themselves; Managers may remind anyone (spec 29.2).
                $recipient = $creator->hasAnyRole(['CEO', 'Admin']) ? $users[$rng->getInt(0, $users->count() - 1)] : $creator;
                $remindAt = match (true) {
                    $i < 6 => $now->addHours(3 + 6 * ($i - 3)),          // 3 within the next 24 hours
                    $i < 11 => $now->addDays($rng->getInt(2, 30))->setTime($rng->getInt(8, 17), 0),
                    default => $now->subDays($rng->getInt(4, 30))->setTime($rng->getInt(1, 9), 0),
                };
            }

            $deliveryTime = $remindAt->subMinutes($leadTime);
            $sent = $deliveryTime->lessThan($now);
            $sentAt = $sent ? $deliveryTime->addMinutes($rng->getInt(0, 1)) : null;

            $reminder = Reminder::query()->create([
                'creator_id' => $creator->id,
                'recipient_id' => $recipient->id,
                'text' => self::TEXTS[$i],
                'remind_at' => $remindAt,
                'send_email' => $i % 2 === 0,
                'sent_at' => $sentAt,
            ]);

            // Spec 29.6: the notification the dispatcher would have created, with the same key.
            if ($sent && $sentAt->greaterThanOrEqualTo($now->subDays(30))) {
                $this->notify($recipient, NotificationCategory::Reminders, 'reminder', 'reminder:'.$reminder->id, ['reminder_id' => $reminder->id], $sentAt, $now);
            }
        }
    }

    /**
     * Pending announcements notify Managers (spec 13.3), newest first, the first CEO and then the
     * first Admin, until the seeded notifications reach NOTIFICATIONS.
     *
     * @param  Collection<int, User>  $users
     */
    private function seedAnnouncementNotifications($users, CarbonImmutable $now): void
    {
        $managers = array_filter([
            $users->first(fn (User $u) => $u->hasRole('CEO')),
            $users->first(fn (User $u) => $u->hasRole('Admin')),
        ]);
        $pending = Announcement::query()->where('status', AnnouncementStatus::Pending->value)
            ->where('created_at', '>=', $now->subDays(30))->where('created_at', '<=', $now)
            ->orderByDesc('created_at')->orderByDesc('id')->get();
        $remaining = self::NOTIFICATIONS - DB::table('notifications')->where('category', NotificationCategory::Reminders->value)->count();

        foreach ($managers as $recipient) {
            foreach ($pending as $announcement) {
                if ($remaining <= 0) {
                    return;
                }
                if ($recipient->id === $announcement->author_id) {
                    continue;
                }
                $remaining--;
                $this->notify(
                    $recipient, NotificationCategory::Announcements, 'announcement_submitted',
                    'announcement:'.$announcement->id.':submitted', ['announcement_id' => $announcement->id],
                    CarbonImmutable::parse($announcement->created_at)->addMinute(), $now,
                );
            }
        }
    }

    /**
     * 3 Pending and 1 Expired invitation with random tokens that are never shown (spec 29.8).
     *
     * @param  Collection<int, User>  $users
     */
    private function seedInvitations($users, CarbonImmutable $now): void
    {
        $inviter = $users->first(fn (User $u) => $u->hasRole('CEO'));
        $plan = [
            ['nadia.invite@example.com', 'Nadia Kamal', 'Staff', 1],
            ['farid.invite@example.com', 'Farid Hassan', 'Staff', 10],
            ['grace.invite@example.com', 'Grace Lim', 'Admin', 30],
            ['victor.invite@example.com', 'Victor Tan', 'Staff', 100], // sent 100 hours ago: expired
        ];
        foreach ($plan as [$email, $name, $role, $hoursAgo]) {
            $sent = $now->subHours($hoursAgo);
            Invitation::query()->create([
                'email' => $email,
                'name' => $name,
                'role' => $role,
                'token_hash' => Invitation::hashToken(Str::random(64)),
                'invited_by' => $inviter?->id,
                'sent_at' => $sent,
                'expires_at' => $sent->addHours((int) config('auth.invitation_expire_hours')),
            ]);
        }
    }

    /**
     * @param  array<string, int>  $payload
     */
    private function notify(User $recipient, NotificationCategory $category, string $type, string $key, array $payload, CarbonImmutable $at, CarbonImmutable $now): void
    {
        $createdAt = $at->greaterThan($now) ? $now : $at;
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => $type,
            'category' => $category->value,
            'idempotency_key' => $key,
            'notifiable_type' => $recipient->getMorphClass(),
            'notifiable_id' => $recipient->id,
            'data' => json_encode($payload),
            // Spec 29.7: older than 3 days is read, newer is unread.
            'read_at' => $createdAt->lessThan($now->subDays(3)) ? $createdAt->addHour() : null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
