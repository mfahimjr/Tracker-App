<?php

namespace App\Support;

use App\Enums\NotificationCategory;
use App\Enums\StageStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TrackerNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The notices of the Deadline_Check (spec 14.2 to 14.8). Dates are compared in the
 * Display_Timezone and the date is part of each key, so each notice is created once
 * per date and a moved date can notify again.
 */
class DeadlineNotices
{
    /**
     * Every notice due at the given instant, as [recipient ids, type, key, payload].
     *
     * @return list<array{0: list<int>, 1: NotificationCategory, 2: string, 3: string, 4: array<string, int|string>}>
     */
    public function due(CarbonInterface $at): array
    {
        $today = CarbonImmutable::instance($at)->setTimezone(config('app.display_timezone'))->startOfDay();
        $todayDate = $today->toDateString();
        $overdueFrom = $today->subDays((int) config('notifications.overdue_window_days'))->toDateString();
        $yesterday = $today->subDay()->toDateString();
        $warnUntil = $today->addDays((int) config('notifications.deadline_warning_days'))->toDateString();
        $notices = [];

        Task::query()->whereNull('completed_at')->whereNotNull('owner_id')
            ->whereDate('due_date', '>=', $overdueFrom)->whereDate('due_date', '<=', $todayDate)
            ->get(['id', 'owner_id', 'due_date'])
            ->each(function (Task $task) use (&$notices, $todayDate) {
                $due = $task->due_date->toDateString();
                $type = $due === $todayDate ? 'task_due' : 'task_overdue';
                $notices[] = [[$task->owner_id], NotificationCategory::ActionItems, $type, $type.':'.$task->id.':'.$due, ['task_id' => $task->id, 'due_date' => $due]];
            });

        Project::query()->with('members:id')
            ->whereHas('stageStatuses', fn (Builder $s) => $s->where('status', '!=', StageStatus::Complete->value))
            ->whereDate('deadline', '>=', $overdueFrom)->whereDate('deadline', '<=', $warnUntil)
            ->get(['id', 'owner_id', 'deadline'])
            ->each(function (Project $project) use (&$notices, $yesterday) {
                $deadline = $project->deadline->toDateString();
                $type = $deadline <= $yesterday ? 'project_overdue' : 'project_deadline';
                $recipients = $project->members->pluck('id')->push($project->owner_id)->filter()->unique()->values()->all();
                $notices[] = [$recipients, NotificationCategory::ProjectDeadlines, $type, $type.':'.$project->id.':'.$deadline, ['project_id' => $project->id, 'deadline' => $deadline]];
            });

        // Phase 3: an overdue invoice tells the Managers, once per due date, in the Billing category.
        $managers = User::role(['CEO', 'Admin'], 'web')->where('is_active', true)->pluck('id')->all();
        if ($managers !== []) {
            Invoice::query()->overdue($todayDate)->whereDate('due_date', '>=', $overdueFrom)
                ->get(['id', 'due_date'])
                ->each(function (Invoice $invoice) use (&$notices, $managers) {
                    $due = $invoice->due_date->toDateString();
                    $notices[] = [$managers, NotificationCategory::Billing, 'invoice_overdue', 'invoice_overdue:'.$invoice->id.':'.$due, ['invoice_id' => $invoice->id, 'due_date' => $due]];
                });
        }

        // Subscriptions due within their reminder window tell the Managers and the owner, once per billing date.
        Subscription::query()->where('status', SubscriptionStatus::Active->value)
            ->whereDate('next_billing_date', '>=', $todayDate)->whereDate('next_billing_date', '<=', $today->addDays(60)->toDateString())
            ->get(['id', 'owner_id', 'next_billing_date', 'reminder_days'])
            ->filter(fn (Subscription $s) => $s->next_billing_date->toDateString() <= $today->addDays($s->reminder_days)->toDateString())
            ->each(function (Subscription $s) use (&$notices, $managers) {
                $date = $s->next_billing_date->toDateString();
                $recipients = array_values(array_unique(array_filter([...$managers, $s->owner_id])));
                $notices[] = [$recipients, NotificationCategory::Billing, 'subscription_renewal', 'subscription_renewal:'.$s->id.':'.$date, ['subscription_id' => $s->id, 'billing_date' => $date]];
            });

        return $notices;
    }

    /** Send every due notice; returns the number of notices considered. */
    public function run(CarbonInterface $at): int
    {
        $notices = $this->due($at);
        $users = User::query()->where('is_active', true)
            ->whereKey(collect($notices)->pluck(0)->flatten()->unique()->all())
            ->get()->keyBy('id');

        foreach ($notices as [$recipientIds, $category, $type, $key, $payload]) {
            foreach ($recipientIds as $id) {
                $users->get($id)?->notifyNow(new TrackerNotification($category, $type, $key, $payload));
            }
        }

        return count($notices);
    }
}
