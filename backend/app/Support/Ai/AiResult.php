<?php

namespace App\Support\Ai;

/** One provider response. Holds no prompt, so it is safe to pass around but never logged. */
final class AiResult
{
    /**
     * @param  list<array{id: string, name: string, input: array<string, mixed>}>  $toolCalls
     */
    public function __construct(
        public readonly string $text,
        public readonly array $toolCalls = [],
        public readonly int $tokensIn = 0,
        public readonly int $tokensOut = 0,
        public readonly bool $demo = false,
        public readonly mixed $raw = null,
    ) {}
}
