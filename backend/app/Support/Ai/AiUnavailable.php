<?php

namespace App\Support\Ai;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * The AI request could not be served: provider timeout, provider error, or a limit (requirements 1.6, 1.8).
 * Renders as `{ message, retry_after }` with 503 or 429. The message never carries prompt text.
 */
class AiUnavailable extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 503, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        $response = response()->json(['message' => $this->getMessage(), 'retry_after' => $this->retryAfter], $this->status);
        if ($this->retryAfter !== null) {
            $response->header('Retry-After', (string) $this->retryAfter);
        }

        return $response;
    }
}
