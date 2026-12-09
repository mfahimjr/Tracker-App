<?php

namespace Tests\Feature;

use App\Enums\LeaveAction;
use App\Events\LeaveDecided;
use App\Events\LeaveSubmitted;
use App\Listeners\NotifyApplicantOfDecision;
use App\Listeners\NotifyManagersOfSubmission;
use App\Models\LeaveApproval;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// Spec 13.6, 13.7: leave notifications use the database channel only, carry identifiers only, and never touch mail or Gmail.
class LeaveNotificationChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function historyEntry(LeaveRequest $leave, LeaveAction $action, User $actor): LeaveApproval
    {
        return LeaveApproval::query()->create([
            'leave_request_id' => $leave->id,
            'actor_id' => $actor->id,
            'action' => $action,
            'note' => 'Private note',
        ]);
    }

    public function test_notification_uses_only_the_database_channel(): void
    {
        $user = $this->userWithRole('Staff');
        $channels = (new LeaveNotification(1, LeaveAction::Submitted, 1))->via($user);

        $this->assertSame(['database'], $channels);
        $this->assertNotContains('mail', $channels);
        $this->assertFalse(method_exists(LeaveNotification::class, 'toMail'));
    }

    public function test_payload_contains_only_identifiers(): void
    {
        $user = $this->userWithRole('Staff');
        $notification = new LeaveNotification(7, LeaveAction::Approved, 9);

        $this->assertSame(
            ['leave_id' => 7, 'action' => 'Approved', 'history_id' => 9],
            $notification->toArray($user)
        );
        $this->assertSame($notification->toArray($user), $notification->toDatabase($user));
    }

    public function test_listeners_send_nothing_by_mail_and_write_database_rows(): void
    {
        Mail::fake();

        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $ceo = $this->userWithRole('CEO');
        $leave = LeaveRequest::factory()->for($staff)->create();

        $submitted = $this->historyEntry($leave, LeaveAction::Submitted, $staff);
        (new NotifyManagersOfSubmission)->handle(new LeaveSubmitted($leave, $submitted));

        $approved = $this->historyEntry($leave, LeaveAction::Approved, $admin);
        (new NotifyApplicantOfDecision)->handle(new LeaveDecided($leave, $approved));

        Mail::assertNothingOutgoing();

        $rows = DatabaseNotification::query()->orderBy('id')->get();
        $this->assertCount(3, $rows);
        $this->assertEqualsCanonicalizing(
            [$admin->id, $ceo->id, $staff->id],
            $rows->pluck('notifiable_id')->all()
        );
        foreach ($rows as $row) {
            $this->assertSame('leave', $row->type);
            $this->assertSame(['leave_id', 'action', 'history_id'], array_keys($row->data));
            $this->assertStringNotContainsString($leave->reason, json_encode($row->data));
            $this->assertStringNotContainsString('Private note', json_encode($row->data));
        }
    }

    public function test_listeners_dispatch_notifications_on_the_database_channel_only(): void
    {
        Mail::fake();
        Notification::fake();

        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $leave = LeaveRequest::factory()->for($staff)->create();

        $submitted = $this->historyEntry($leave, LeaveAction::Submitted, $staff);
        (new NotifyManagersOfSubmission)->handle(new LeaveSubmitted($leave, $submitted));

        $rejected = $this->historyEntry($leave, LeaveAction::Rejected, $admin);
        (new NotifyApplicantOfDecision)->handle(new LeaveDecided($leave, $rejected));

        $onlyDatabase = fn (LeaveNotification $notification, array $channels): bool => $channels === ['database'];
        Notification::assertSentTo($admin, LeaveNotification::class, $onlyDatabase);
        Notification::assertSentTo($staff, LeaveNotification::class, $onlyDatabase);
        Notification::assertCount(2);
        Mail::assertNothingOutgoing();
    }

    public function test_listener_and_notification_sources_do_not_reference_mail_or_gmail(): void
    {
        // Narrowed to the leave classes (phase 2 completion 32.11): reminders, resets and invitations may send mail.
        $files = array_map(fn (string $path) => new \SplFileInfo($path), [
            app_path('Listeners/NotifyManagersOfSubmission.php'),
            app_path('Listeners/NotifyApplicantOfDecision.php'),
            app_path('Notifications/LeaveNotification.php'),
        ]);

        $forbidden = ['/gmail/i', '/Facades\\\\Mail\b/', '/\bMail::/', '/\bMailable\b/', '/\bMailMessage\b/', '/\btoMail\b/', "/'mail'/"];

        foreach ($files as $file) {
            $source = (string) file_get_contents($file->getPathname());
            foreach ($forbidden as $pattern) {
                $this->assertDoesNotMatchRegularExpression($pattern, $source, "{$file->getFilename()} matches {$pattern}");
            }
        }
    }
}
