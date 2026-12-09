<?php

namespace App\Notifications\Channels;

use App\Enums\NotificationCategory;
use App\Models\User;
use App\Support\Preferences;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * Database channel that stores the category and idempotency key of a
 * notification (spec 12.1, 12.2) and honours the recipient's Preferences (spec 12.7).
 * The unique index on recipient and key makes repeated or concurrent sends
 * leave exactly one row (spec 12.3).
 */
class CategorizedDatabaseChannel extends DatabaseChannel
{
    public function send($notifiable, Notification $notification)
    {
        $category = method_exists($notification, 'category') ? $notification->category() : null;

        // Callers choose recipients (and whether inactive users count, as leave decisions do).
        if ($category instanceof NotificationCategory && $notifiable instanceof User
            && ! Preferences::wantsInApp($notifiable, $category)) {
            return null;
        }

        try {
            return parent::send($notifiable, $notification);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    protected function buildPayload($notifiable, Notification $notification)
    {
        $payload = parent::buildPayload($notifiable, $notification);

        if (method_exists($notification, 'category')) {
            $payload['category'] = $notification->category()->value;
        }
        if (method_exists($notification, 'idempotencyKey')) {
            $payload['idempotency_key'] = $notification->idempotencyKey();
        }

        return $payload;
    }
}
