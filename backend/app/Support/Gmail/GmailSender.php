<?php

namespace App\Support\Gmail;

use App\Models\GmailConnection;

/** Sends one plain-text message as the connected user (tracker-2-phase4-integrations, requirement 7). */
interface GmailSender
{
    /**
     * @param  list<string>  $to
     * @return string the provider's message id
     *
     * @throws GmailFailed
     */
    public function send(GmailConnection $connection, array $to, string $subject, string $body): string;
}
