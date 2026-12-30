<?php

namespace App\Support\Gmail;

use App\Enums\NotificationCategory;
use App\Jobs\SendTrackerNotification;
use App\Models\GmailConnection;
use App\Support\IntegrationStatus;

/** Mode, sender and connection state for Gmail (tracker-2-phase4-integrations, requirements 6.1 and 6.7). */
class GmailManager
{
    /**
     * @return array{mode: string, configured: bool, reason: ?string}
     */
    public function status(): array
    {
        return IntegrationStatus::resolve((string) config('services.gmail.mode'), 'simulator', [
            'GOOGLE_CLIENT_ID' => config('services.gmail.client_id'),
            'GOOGLE_CLIENT_SECRET' => config('services.gmail.client_secret'),
            'GOOGLE_REDIRECT_URI' => config('services.gmail.redirect'),
        ], 'GMAIL_MODE');
    }

    public function live(): bool
    {
        return $this->status()['mode'] === 'live';
    }

    /** A simulated connection always uses the simulator, even after live mode is switched on. */
    public function senderFor(GmailConnection $connection): GmailSender
    {
        return $connection->simulated || ! $this->live() ? app(SimulatorGmailSender::class) : app(GoogleGmailSender::class);
    }

    /** Requirement 6.7: stop sending and tell the user once per connection. */
    public function markNeedsReconnect(GmailConnection $connection): void
    {
        if ($connection->status === 'needs_reconnect') {
            return;
        }
        $connection->forceFill(['status' => 'needs_reconnect', 'access_token' => null])->save();
        SendTrackerNotification::dispatch([$connection->user_id], NotificationCategory::Reminders, 'gmail_reconnect',
            'gmail-reconnect:'.$connection->id.':'.$connection->created_at?->timestamp, ['gmail_connection_id' => $connection->id]);
    }
}
