<?php

namespace App\Support\Ai;

/**
 * tracker-2-phase4-ai, requirement 1.1. Demo and live modes share everything above this interface.
 *
 * Messages are provider neutral:
 * - ['role' => 'user', 'content' => string]
 * - ['role' => 'assistant', 'content' => string, 'tool_calls' => list<array{id: string, name: string, input: array}>, 'raw' => mixed]
 * - ['role' => 'tool', 'results' => list<array{id: string, content: string, is_error: bool}>]
 *
 * `raw` is the provider's own content for that turn. The live provider sends it back unchanged inside a tool
 * round, which keeps Claude's thinking blocks valid.
 */
interface AiProvider
{
    /** demo | live */
    public function mode(): string;

    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array{name: string, description: string, schema: array<string, mixed>}>  $tools
     * @param  array{feature?: string, json_schema?: array<string, mixed>, max_tokens?: int}  $options
     *
     * @throws AiUnavailable
     */
    public function complete(string $system, array $messages, array $tools = [], array $options = []): AiResult;

    /**
     * Embeddings for the given texts, or null when the provider has none. Claude offers no embeddings API,
     * so retrieval is keyword based in both modes.
     *
     * @param  list<string>  $texts
     * @return list<list<float>>|null
     */
    public function embed(array $texts): ?array;

    /** @throws AiUnavailable when the provider cannot transcribe audio */
    public function transcribe(string $path): string;
}
