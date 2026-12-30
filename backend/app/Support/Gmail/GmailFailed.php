<?php

namespace App\Support\Gmail;

use RuntimeException;

/**
 * A Gmail or Google OAuth call failed. `code` is short and safe to store (for example "rate_limited",
 * "server_error", "invalid_grant"); `retryable` says whether the job should try again.
 */
class GmailFailed extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly bool $retryable = false, public readonly bool $reconnect = false)
    {
        parent::__construct('Gmail request failed: '.$errorCode);
    }
}
