<?php

namespace App\Support;

use App\Models\Alert;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\Invoice;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\Reminder;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * Builds notification text at request time from the related record and the
 * viewer's permissions (spec 15.3 to 15.6). Payloads hold identifiers only, so
 * restricted leave and attendance data never reach the stored notification.
 */
class NotificationPresenter
{
    public const UNAVAILABLE = 'This item is no longer available';

    /** @var array<string, Collection<int, mixed>> */
    private array $records = [];

    /**
     * Load the related records of one page with one query per record type (spec 15.15).
     *
     * @param  iterable<DatabaseNotification>  $notifications
     */
    public function __construct(private User $viewer, iterable $notifications)
    {
        $ids = [];
        foreach ($notifications as $n) {
            foreach (['leave_id', 'reminder_id', 'task_id', 'comment_id', 'project_id', 'announcement_id', 'attendance_id', 'invoice_id', 'subscription_id', 'alert_id'] as $key) {
                if (isset($n->data[$key])) {
                    $ids[$key][] = (int) $n->data[$key];
                }
            }
        }

        $this->records = [
            'leave_id' => LeaveRequest::query()->with('user:id,name')->findMany($ids['leave_id'] ?? [])->keyBy('id'),
            'reminder_id' => Reminder::query()->with('creator:id,name')->findMany($ids['reminder_id'] ?? [])->keyBy('id'),
            'task_id' => Task::query()->with('project:id,name')->findMany($ids['task_id'] ?? [])->keyBy('id'),
            'comment_id' => TaskComment::query()->with('user:id,name')->findMany($ids['comment_id'] ?? [])->keyBy('id'),
            'project_id' => Project::query()->findMany($ids['project_id'] ?? [])->keyBy('id'),
            'announcement_id' => Announcement::query()->findMany($ids['announcement_id'] ?? [])->keyBy('id'),
            'attendance_id' => AttendanceRecord::query()->with('user:id,name')->findMany($ids['attendance_id'] ?? [])->keyBy('id'),
            'invoice_id' => Invoice::query()->findMany($ids['invoice_id'] ?? [])->keyBy('id'),
            'subscription_id' => Subscription::query()->findMany($ids['subscription_id'] ?? [])->keyBy('id'),
            'alert_id' => Alert::query()->findMany($ids['alert_id'] ?? [])->keyBy('id'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(DatabaseNotification $n): array
    {
        [$title, $description, $related] = $this->describe($n) ?? [$this->fallbackTitle($n->type), self::UNAVAILABLE, null];

        return [
            'id' => $n->id,
            'category' => $n->category,
            'type' => $n->type,
            'title' => $title,
            'description' => $description,
            'read' => $n->read_at !== null,
            'read_at' => $n->read_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'created_at' => $n->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'related' => $related,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: array<string, mixed>}|null
     */
    private function describe(DatabaseNotification $n): ?array
    {
        $data = $n->data;

        return match ($n->type) {
            'leave' => $this->leave($this->find('leave_id', $data), (string) ($data['action'] ?? '')),
            'reminder' => $this->reminder($this->find('reminder_id', $data)),
            'task_due', 'task_overdue' => $this->task($this->find('task_id', $data), $n->type === 'task_overdue'),
            'task_comment' => $this->taskComment($this->find('task_id', $data), $this->find('comment_id', $data)),
            'project_deadline', 'project_overdue' => $this->project($this->find('project_id', $data), $n->type === 'project_overdue'),
            'announcement_submitted', 'announcement_decided' => $this->announcement($this->find('announcement_id', $data), $n->type, (string) ($data['decision'] ?? '')),
            'attendance_flagged' => $this->attendance($this->find('attendance_id', $data)),
            'invoice_overdue' => $this->invoice($this->find('invoice_id', $data)),
            'alert' => $this->alert($this->find('alert_id', $data)),
            'gmail_reconnect' => ['Reconnect Gmail', 'Tracker can no longer send email as you. Reconnect Gmail in Settings.', ['type' => 'settings', 'tab' => 'email']],
            'subscription_renewal' => $this->subscription($this->find('subscription_id', $data), (string) ($data['billing_date'] ?? '')),
            default => null,
        };
    }

    /** @param array<string, mixed> $data */
    private function find(string $key, array $data): mixed
    {
        return isset($data[$key]) ? $this->records[$key]->get((int) $data[$key]) : null;
    }

    private function leave(?LeaveRequest $leave, string $action): ?array
    {
        if ($leave === null || ! $this->viewer->can('view', $leave)) {
            return null;
        }
        $type = $leave->typeLabelFor($this->viewer);
        $dates = $this->dateRange($leave->start_date->toDateString(), $leave->end_date->toDateString());
        $own = $leave->user_id === $this->viewer->id;

        $title = match ($action) {
            'Submitted' => 'Leave request from '.$leave->user->name,
            'Updated' => $leave->user->name.' updated a leave request',
            'Approved' => $own ? 'Your leave was approved' : 'Leave approved',
            'Rejected' => $own ? 'Your leave was rejected' : 'Leave rejected',
            'Cancelled' => $own ? 'Your leave was cancelled' : 'Leave cancelled',
            'Clarification requested' => 'Clarification requested on your leave',
            default => 'Leave update',
        };

        return [$title, $type.' leave · '.$dates, ['type' => 'leave', 'id' => $leave->id]];
    }

    private function reminder(?Reminder $reminder): ?array
    {
        if ($reminder === null || ! $this->viewer->can('view', $reminder)) {
            return null;
        }

        return ['Reminder from '.$reminder->creator->name, $reminder->text, ['type' => 'reminder', 'id' => $reminder->id]];
    }

    private function task(?Task $task, bool $overdue): ?array
    {
        if ($task === null || ! $this->viewer->can('view', $task)) {
            return null;
        }

        return [
            $overdue ? 'Action item overdue' : 'Action item due today',
            $task->text.' · '.$task->project->name,
            ['type' => 'task', 'id' => $task->id, 'project_id' => $task->project_id],
        ];
    }

    /** A new comment: who wrote it, on which action item and project. The comment text is not repeated. */
    private function taskComment(?Task $task, ?TaskComment $comment): ?array
    {
        if ($task === null || ! $this->viewer->can('viewDetails', $task)) {
            return null;
        }
        $author = $comment?->user?->name;

        return [
            $author ? $author.' commented on an action item' : 'New comment on an action item',
            $task->text.' - '.$task->project->name,
            ['type' => 'task', 'id' => $task->id, 'project_id' => $task->project_id],
        ];
    }

    private function project(?Project $project, bool $overdue): ?array
    {
        if ($project === null || ! $this->viewer->can('view', $project)) {
            return null;
        }
        $deadline = $project->deadline?->toDateString();

        return [
            $overdue ? 'Project overdue' : 'Project deadline approaching',
            $project->name.($deadline ? ' · due '.$this->date($deadline) : ''),
            ['type' => 'project', 'id' => $project->id],
        ];
    }

    private function announcement(?Announcement $announcement, string $type, string $decision): ?array
    {
        if ($announcement === null) {
            return null;
        }
        $title = $type === 'announcement_submitted'
            ? 'Announcement awaiting approval'
            : 'Your announcement was '.strtolower($decision ?: $announcement->status->value);

        return [$title, $announcement->title, [
            'type' => 'announcement',
            'id' => $announcement->id,
            'status' => $type === 'announcement_submitted' ? 'Pending' : ($decision ?: $announcement->status->value),
        ]];
    }

    private function attendance(?AttendanceRecord $record): ?array
    {
        if ($record === null || ! $this->viewer->can('view', $record)) {
            return null;
        }
        $when = CarbonImmutable::instance($record->clock_in_at)->setTimezone(config('app.display_timezone'))->format('j M, g:i A');

        return [
            'Clock-in needs review',
            $record->user->name.' · '.$record->verification->value.' · '.$when,
            ['type' => 'attendance', 'id' => $record->id],
        ];
    }

    /** tracker-2-phase4-integrations 4.4: built from the stored alert; gone or expired reads as unavailable. */
    private function alert(?Alert $alert): array
    {
        if ($alert === null || ! $alert->isActive()) {
            return ['Weather or flood alert', 'Alert no longer available', null];
        }
        $label = ['danger' => 'Danger', 'warning' => 'Warning', 'watch' => 'Watch', 'info' => 'Notice'][$alert->severity] ?? 'Alert';

        return [
            ($alert->demo ? 'Demo ' : '').$label.': '.$alert->title,
            implode(', ', (array) $alert->areas).($alert->demo ? ' · Demo data' : ''),
            ['type' => 'alert', 'id' => $alert->id],
        ];
    }

    private function invoice(?Invoice $invoice): ?array
    {
        if ($invoice === null || ! $this->viewer->can('view', $invoice)) {
            return null;
        }
        $state = $invoice->isOverdue() ? 'balance RM '.number_format($invoice->balanceSen() / 100, 2) : 'now '.strtolower($invoice->displayStatus());

        return [
            'Invoice overdue',
            $invoice->number.' · '.$invoice->client_name.' · '.$state,
            ['type' => 'invoice', 'id' => $invoice->id],
        ];
    }

    /** Managers open the subscription; an owner without finance access still sees what renews and when. */
    private function subscription(?Subscription $subscription, string $billingDate): ?array
    {
        if ($subscription === null || ! ($this->viewer->can('view', $subscription) || $subscription->owner_id === $this->viewer->id)) {
            return null;
        }
        $amount = $subscription->currency.' '.number_format($subscription->amount_minor / 100, 2);

        return [
            'Subscription renews soon',
            $subscription->name.' · '.$amount.' on '.($billingDate !== '' ? $this->date($billingDate) : $this->date($subscription->next_billing_date->toDateString())),
            $this->viewer->can('view', $subscription) ? ['type' => 'subscription', 'id' => $subscription->id] : null,
        ];
    }

    private function fallbackTitle(string $type): string
    {
        return match (true) {
            $type === 'leave' => 'Leave update',
            $type === 'reminder' => 'Reminder',
            str_starts_with($type, 'task_') => 'Action item',
            str_starts_with($type, 'project_') => 'Project deadline',
            str_starts_with($type, 'announcement_') => 'Announcement',
            str_starts_with($type, 'attendance_') => 'Attendance',
            str_starts_with($type, 'invoice_'), str_starts_with($type, 'subscription_') => 'Billing',
            default => 'Notification',
        };
    }

    private function date(string $date): string
    {
        return CarbonImmutable::parse($date)->format('j M Y');
    }

    private function dateRange(string $from, string $to): string
    {
        return $from === $to ? $this->date($from) : $this->date($from).' to '.$this->date($to);
    }
}
