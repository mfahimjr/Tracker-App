<?php

namespace App\Notifications;

use App\Enums\LeaveAction;
use App\Enums\NotificationCategory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;

/**
 * Database-only leave notification. The payload carries identifiers only:
 * reason, notes and attachment name are never included (spec 13.6), and no
 * mail channel is used in this slice (spec 13.7).
 */
class LeaveNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $leaveId,
        public readonly LeaveAction $action,
        public readonly int $historyId,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Fixed type so listeners can look up existing rows by type plus payload
     * when enforcing idempotency (spec 13.5).
     */
    public function databaseType(object $notifiable): string
    {
        return 'leave';
    }

    public function category(): NotificationCategory
    {
        return NotificationCategory::Leave;
    }

    /** Leave history entry and action (spec 12.2). */
    public function idempotencyKey(): string
    {
        return 'leave:'.$this->historyId.':'.$this->action->value;
    }

    /**
     * Whether the recipient already holds a notification for this history
     * entry and action. The idempotency key is history id plus action; the
     * history entry belongs to exactly one leave request (spec 13.5).
     */
    public static function existsFor(Model $recipient, LeaveAction $action, int $historyId): bool
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', $recipient->getMorphClass())
            ->where('notifiable_id', $recipient->getKey())
            ->where('type', 'leave')
            ->where('data->history_id', $historyId)
            ->where('data->action', $action->value)
            ->exists();
    }

    /**
     * @return array{leave_id: int, action: string, history_id: int}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'leave_id' => $this->leaveId,
            'action' => $this->action->value,
            'history_id' => $this->historyId,
        ];
    }

    /**
     * @return array{leave_id: int, action: string, history_id: int}
     */
    public function toDatabase(object $notifiable): array
    {
        return $this->toArray($notifiable);
    }
}
