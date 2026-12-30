<?php

namespace App\Console\Commands;

use App\Enums\LeadTime;
use App\Jobs\ProcessReminder;
use App\Models\Reminder;
use App\Support\Preferences;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Reminder_Dispatcher (spec 10.1 to 10.3). Queues every Scheduled Reminder whose
 * Delivery_Time (Remind_At minus the Recipient's current Lead_Time) has passed.
 */
#[Signature('reminders:dispatch')]
#[Description('Queue the delivery of reminders that are due')]
class DispatchReminders extends Command
{
    public function handle(): int
    {
        $now = now();
        $horizon = $now->copy()->addMinutes(max(array_column(LeadTime::cases(), 'value')));
        $queued = 0;

        Reminder::query()->with('recipient')->whereNull('sent_at')->where('remind_at', '<=', $horizon)
            ->orderBy('remind_at')->chunkById(200, function ($reminders) use ($now, &$queued) {
                foreach ($reminders as $reminder) {
                    $deliveryTime = $reminder->remind_at->subMinutes(Preferences::leadMinutes($reminder->recipient));
                    if ($deliveryTime->lessThanOrEqualTo($now)) {
                        ProcessReminder::dispatch($reminder->id);
                        $queued++;
                    }
                }
            });

        $this->info("Queued {$queued} reminder(s).");

        return self::SUCCESS;
    }
}
