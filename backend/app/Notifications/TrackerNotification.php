<?php

namespace App\Notifications;

use App\Enums\NotificationCategory;
use Illuminate\Notifications\Notification;

/**
 * In-app notification for reminders, deadlines, announcements and attendance.
 * Stores identifiers only (spec 12.4); the Notification API builds the text
 * when it lists notifications (spec 15.4). Sent with notifyNow from queued
 * jobs, so the existence check and the insert share one job (spec 12.6).
 */
class TrackerNotification extends Notification
{
    /**
     * @param  array<string, int|string|null>  $payload
     */
    public function __construct(
        public readonly NotificationCategory $notificationCategory,
        public readonly string $type,
        public readonly string $key,
        public readonly array $payload,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type;
    }

    public function category(): NotificationCategory
    {
        return $this->notificationCategory;
    }

    public function idempotencyKey(): string
    {
        return $this->key;
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toDatabase(object $notifiable): array
    {
        return $this->payload;
    }
}
