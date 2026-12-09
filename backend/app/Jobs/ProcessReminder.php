<?php

namespace App\Jobs;

use App\Enums\NotificationCategory;
use App\Mail\ReminderMail;
use App\Models\Reminder;
use App\Notifications\TrackerNotification;
use App\Support\Preferences;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Delivers one Reminder (spec 10.4 to 10.8). The row lock and the sent_at check
 * make repeated dispatcher runs and job retries deliver at most once.
 */
class ProcessReminder implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $reminderId) {}

    public function handle(): void
    {
        DB::transaction(function () {
            $reminder = Reminder::query()->with(['recipient', 'creator'])->lockForUpdate()->find($this->reminderId);
            if ($reminder === null || $reminder->isSent()) {
                return;
            }

            $reminder->forceFill(['sent_at' => now()])->save();

            $recipient = $reminder->recipient;
            if (! $recipient->is_active) {
                return;
            }

            // The channel checks the In-app switch and the Reminders category itself.
            $recipient->notifyNow(new TrackerNotification(
                NotificationCategory::Reminders, 'reminder', 'reminder:'.$reminder->id, ['reminder_id' => $reminder->id],
            ));

            if ($reminder->send_email && Preferences::wantsEmail($recipient, NotificationCategory::Reminders)) {
                // Queued after commit, so a rolled-back run sends nothing.
                Mail::to($recipient->email)->queue((new ReminderMail($reminder))->afterCommit());
            }
        });
    }
}
