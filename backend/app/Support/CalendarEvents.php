<?php

namespace App\Support;

use App\Enums\InvoiceStatus;
use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Invoice;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\Reminder;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Calendar events a user may see in a date range, inclusive (spec 12.2). Shared by the Calendar endpoint and
 * the Assistant's upcoming_events tool, so both apply the same visibility.
 */
class CalendarEvents
{
    /**
     * @return list<array<string, mixed>>
     */
    public function between(User $viewer, string $from, string $to): array
    {
        $visible = Project::query()->visibleTo($viewer);

        $events = [];

        (clone $visible)
            ->where(fn ($q) => $q
                ->where(fn ($d) => $d->whereDate('projects.start_date', '>=', $from)->whereDate('projects.start_date', '<=', $to))
                ->orWhere(fn ($d) => $d->whereDate('projects.deadline', '>=', $from)->whereDate('projects.deadline', '<=', $to)))
            ->get(['projects.id', 'projects.name', 'projects.start_date', 'projects.deadline'])
            ->each(function (Project $project) use (&$events, $from, $to) {
                foreach (['project_start' => 'start_date', 'project_deadline' => 'deadline'] as $type => $column) {
                    $date = $project->{$column}?->toDateString();
                    if ($date !== null && $date >= $from && $date <= $to) {
                        $events[] = [
                            'id' => $type.'-'.$project->id,
                            'type' => $type,
                            'title' => $project->name,
                            'date' => $date,
                            'project_id' => $project->id,
                        ];
                    }
                }
            });

        Task::query()
            ->whereIn('project_id', (clone $visible)->select('projects.id'))
            ->whereDate('due_date', '>=', $from)->whereDate('due_date', '<=', $to)
            ->get(['id', 'project_id', 'text', 'due_date'])
            ->each(function (Task $task) use (&$events) {
                $events[] = [
                    'id' => 'task_due-'.$task->id,
                    'type' => 'task_due',
                    'title' => $task->text,
                    'date' => $task->due_date->toDateString(),
                    'project_id' => $task->project_id,
                    'task_id' => $task->id,
                ];
            });

        // Approved leave, one event per working day. Shared with everyone, like the daily roster.
        LeaveRequest::query()
            ->with('user:id,name')
            ->where('status', LeaveStatus::Approved->value)
            ->overlapping($from, $to)
            ->get(['id', 'user_id', 'type', 'period', 'start_date', 'end_date'])
            ->each(function (LeaveRequest $leave) use (&$events, $from, $to, $viewer) {
                $typeLabel = $leave->typeLabelFor($viewer);
                $day = CarbonImmutable::parse(max($from, $leave->start_date->toDateString()));
                $last = min($to, $leave->end_date->toDateString());
                for (; $day->toDateString() <= $last; $day = $day->addDay()) {
                    if ($day->isWeekend()) {
                        continue;
                    }
                    $events[] = [
                        'id' => 'leave-'.$leave->id.'-'.$day->toDateString(),
                        'type' => 'leave',
                        'title' => sprintf('%s · %s%s', $leave->user->name, $typeLabel,
                            $leave->period === LeavePeriod::Full ? '' : ' ('.$leave->period->value.')'),
                        'date' => $day->toDateString(),
                        'leave_id' => $leave->id,
                        // Spec 17.4: others open the daily roster instead of the request.
                        'can_open' => $viewer->can('view', $leave),
                    ];
                }
            });

        // Spec 17.1 to 17.3: the viewer's Own_Reminders whose Remind_At falls in the range, in the Display_Timezone.
        $tz = config('app.display_timezone');
        Reminder::query()->ownedBy($viewer)
            ->where('remind_at', '>=', CarbonImmutable::parse($from, $tz)->startOfDay()->utc())
            ->where('remind_at', '<=', CarbonImmutable::parse($to, $tz)->endOfDay()->utc())
            ->get(['id', 'text', 'remind_at', 'sent_at'])
            ->each(function (Reminder $reminder) use (&$events, $tz) {
                $local = $reminder->remind_at->setTimezone($tz);
                $events[] = [
                    'id' => 'reminder-'.$reminder->id,
                    'type' => 'reminder',
                    'title' => $reminder->text,
                    'date' => $local->toDateString(),
                    'time' => $local->format('H:i'),
                    'reminder_id' => $reminder->id,
                    'status' => $reminder->isSent() ? 'Sent' : 'Scheduled',
                ];
            });

        // Phase 3: unpaid invoice due dates, for those who may see finance.
        if ($viewer->can('viewAny', Invoice::class)) {
            Invoice::query()->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::PartiallyPaid->value])
                ->whereDate('due_date', '>=', $from)->whereDate('due_date', '<=', $to)
                ->get(['id', 'number', 'client_name', 'due_date'])
                ->each(function (Invoice $invoice) use (&$events) {
                    $events[] = [
                        'id' => 'invoice_due-'.$invoice->id,
                        'type' => 'invoice_due',
                        'title' => $invoice->number.' · '.$invoice->client_name,
                        'date' => $invoice->due_date->toDateString(),
                        'invoice_id' => $invoice->id,
                    ];
                });
        }

        // Phase 3: subscription renewals, for those who may see finance.
        if ($viewer->can('viewAny', Subscription::class)) {
            Subscription::query()->where('status', SubscriptionStatus::Active->value)
                ->whereDate('next_billing_date', '>=', $from)->whereDate('next_billing_date', '<=', $to)
                ->get(['id', 'name', 'next_billing_date'])
                ->each(function (Subscription $s) use (&$events) {
                    $events[] = [
                        'id' => 'renewal-'.$s->id,
                        'type' => 'renewal',
                        'title' => $s->name,
                        'date' => $s->next_billing_date->toDateString(),
                        'subscription_id' => $s->id,
                    ];
                });
        }

        // tracker-2-phase4-ai, requirement 8.3: meetings the viewer may read, on their Malaysian date.
        Meeting::query()->readableBy($viewer)
            ->where('starts_at', '>=', CarbonImmutable::parse($from, $tz)->startOfDay()->utc())
            ->where('starts_at', '<=', CarbonImmutable::parse($to, $tz)->endOfDay()->utc())
            ->get(['id', 'title', 'starts_at', 'project_id'])
            ->each(function (Meeting $meeting) use (&$events, $tz) {
                $local = $meeting->starts_at->setTimezone($tz);
                $events[] = [
                    'id' => 'meeting-'.$meeting->id,
                    'type' => 'meeting',
                    'title' => $meeting->title,
                    'date' => $local->toDateString(),
                    'time' => $local->format('H:i'),
                    'meeting_id' => $meeting->id,
                    'project_id' => $meeting->project_id,
                ];
            });

        usort($events, fn (array $a, array $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);

        return $events;
    }
}
