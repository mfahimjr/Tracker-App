<?php

namespace App\Jobs;

use App\Models\GmailConnection;
use App\Models\GmailMessage;
use App\Support\Gmail\GmailFailed;
use App\Support\Gmail\GmailManager;
use App\Support\IntegrationStatus;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one Gmail message (tracker-2-phase4-integrations, requirement 7.3). The body travels only in this
 * encrypted job payload, never in gmail_messages. 429 and 5xx are retried with backoff, then the record is
 * marked failed with the code; a revoked grant marks the connection needs_reconnect.
 */
class SendGmailMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $messageId, public readonly string $body) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(GmailManager $gmail): void
    {
        $message = GmailMessage::query()->find($this->messageId);
        if ($message === null || $message->status !== 'queued') {
            return;
        }
        $connection = GmailConnection::query()->where('user_id', $message->user_id)->first();
        if ($connection === null || ! $connection->isActive()) {
            $message->forceFill(['status' => 'failed', 'error_code' => 'not_connected'])->save();

            return;
        }

        try {
            $id = $gmail->senderFor($connection)->send($connection, $message->recipients, $message->subject, $this->body);
        } catch (GmailFailed $e) {
            if ($e->reconnect) {
                $gmail->markNeedsReconnect($connection);
            }
            if ($e->retryable && $this->attempts() < $this->tries) {
                $this->release($this->backoff()[$this->attempts() - 1] ?? 600);

                return;
            }
            $message->forceFill(['status' => 'failed', 'error_code' => $e->errorCode])->save();
            if (! $connection->simulated) {
                IntegrationStatus::record('gmail', false, 'Send failed: '.$e->errorCode);
            }

            return;
        }

        $message->forceFill(['status' => 'sent', 'google_message_id' => $id, 'sent_at' => now()])->save();
        if (! $connection->simulated) {
            IntegrationStatus::record('gmail', true);
        }
    }

    public function failed(?Throwable $e): void
    {
        GmailMessage::query()->whereKey($this->messageId)->where('status', 'queued')->update(['status' => 'failed', 'error_code' => 'job_failed']);
    }
}
