<?php

namespace App\Support\Gmail;

use App\Models\GmailConnection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Simulator mode (tracker-2-phase4-integrations, requirement 6.1): no call to Google. The send is written to
 * the `mail` log channel with recipients and subject, never the body.
 */
class SimulatorGmailSender implements GmailSender
{
    public function send(GmailConnection $connection, array $to, string $subject, string $body): string
    {
        $id = 'sim-'.Str::lower(Str::random(16));
        Log::channel('mail')->info('Simulated Gmail send (nothing was delivered)', [
            'from' => $connection->google_email, 'to' => $to, 'subject' => $subject, 'id' => $id, 'body_chars' => mb_strlen($body),
        ]);

        return $id;
    }
}
