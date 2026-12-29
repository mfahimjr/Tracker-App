<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A file or a Directories action was refused. `$status` is the HTTP status it carries when it ends a
 * request (422, 409 or 404). Inside an upload batch it is reported per file instead.
 */
class UploadRejected extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(
            ['message' => $this->getMessage()] + ($this->status === 422 ? ['errors' => ['file' => [$this->getMessage()]]] : []),
            $this->status,
        );
    }
}
