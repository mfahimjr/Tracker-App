<?php

namespace App\Console\Commands;

use App\Support\DeadlineNotices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Deadline_Check (spec 14). Runs hourly; idempotency keys make reruns harmless. */
#[Signature('notifications:deadlines')]
#[Description('Notify owners and members of due and overdue action items and project deadlines')]
class CheckDeadlines extends Command
{
    public function handle(DeadlineNotices $notices): int
    {
        $created = $notices->run(now());
        $this->info("Checked deadlines, {$created} notice(s) sent.");

        return self::SUCCESS;
    }
}
