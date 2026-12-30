<?php

namespace App\Support\Ai\Tools;

use App\Models\User;

/**
 * A read-only lookup the Assistant may call (tracker-2-phase4-ai, requirement 6.1). It runs as the asking user
 * through the same scopes and policies as the API. Results carry `summary` and `items`, each item a `label`
 * plus facts, so the demo provider can describe them and the live model can read them.
 */
interface AiTool
{
    public function name(): string;

    public function description(): string;

    /** JSON Schema of the arguments. Arguments are validated against it before run() (requirement 6.4). */
    public function schema(): array;

    /** True for finance Tools, offered to Managers only (requirement 6.3). */
    public function managersOnly(): bool;

    /**
     * @param  array<string, mixed>  $input
     * @return array{summary: string, items: list<array<string, mixed>>, citations?: list<array<string, mixed>>}
     */
    public function run(User $user, array $input): array;
}
