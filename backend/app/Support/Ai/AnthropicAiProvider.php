<?php

namespace App\Support\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Illuminate\Support\Facades\Log;

/**
 * Live mode through Claude with the official SDK (tracker-2-phase4-ai, requirement 1.1). Only used when
 * AI_MODE=live and AI_API_KEY are set. Errors become AiUnavailable; nothing of the prompt is logged.
 *
 * The model always thinks, so the assistant content of each response is sent back unchanged inside a tool
 * round. Earlier turns are sent as plain text, so no older thinking block is ever replayed.
 */
class AnthropicAiProvider implements AiProvider
{
    private ?Client $client = null;

    public function mode(): string
    {
        return 'live';
    }

    public function complete(string $system, array $messages, array $tools = [], array $options = []): AiResult
    {
        $apiMessages = $this->messages($messages);
        $size = strlen($system) + strlen((string) json_encode($apiMessages, JSON_PARTIAL_OUTPUT_ON_ERROR));
        if ($size > (int) config('ai.max_prompt_chars')) {
            throw new AiUnavailable('This request is too large for the AI. Ask about less at once.', 422);
        }

        $outputConfig = ['effort' => (string) config('ai.effort')];
        if (isset($options['json_schema'])) {
            $outputConfig['format'] = ['type' => 'json_schema', 'schema' => $options['json_schema']];
        }

        try {
            $response = $this->client()->beta->messages->create(
                maxTokens: (int) ($options['max_tokens'] ?? config('ai.max_tokens')),
                messages: $apiMessages,
                model: (string) config('ai.model'),
                // Server-side fallback when the model declines for policy reasons.
                fallbacks: 'default',
                outputConfig: $outputConfig,
                system: $system,
                tools: $tools === [] ? null : array_map(fn (array $t) => [
                    'name' => $t['name'],
                    'description' => $t['description'],
                    'inputSchema' => $t['schema'],
                ], $tools),
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (RateLimitException) {
            throw new AiUnavailable('The AI service is busy. Try again in a minute.', 503, 60);
        } catch (AuthenticationException|PermissionDeniedException $e) {
            Log::error('ai provider rejected the key', ['exception' => $e::class]);
            throw new AiUnavailable('The AI service is not configured correctly. Ask a Manager to check the AI settings.', 503);
        } catch (APITimeoutException|APIConnectionException $e) {
            Log::warning('ai provider unreachable', ['exception' => $e::class]);
            throw new AiUnavailable('The AI service did not answer in time. Try again.', 503, 30);
        } catch (APIStatusException $e) {
            Log::warning('ai provider error', ['exception' => $e::class, 'type' => $e->type?->value]);
            throw new AiUnavailable('The AI service is unavailable. Try again later.', 503, 60);
        }

        if ($response->stopReason === 'refusal') {
            throw new AiUnavailable('The AI declined this request. Try rephrasing it.', 422);
        }

        $text = '';
        $calls = [];
        foreach ($response->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            } elseif ($block->type === 'tool_use') {
                $calls[] = ['id' => $block->id, 'name' => $block->name, 'input' => is_array($block->input) ? $block->input : []];
            }
        }

        return new AiResult(
            trim($text),
            $calls,
            (int) $response->usage->inputTokens + (int) $response->usage->cacheReadInputTokens + (int) $response->usage->cacheCreationInputTokens,
            (int) $response->usage->outputTokens,
            false,
            $response->content,
        );
    }

    public function embed(array $texts): ?array
    {
        return null;
    }

    public function transcribe(string $path): string
    {
        throw new AiUnavailable('Audio transcription is not available with the configured AI provider. Paste the transcript instead.', 422);
    }

    /**
     * Neutral messages to the API shape. Tool results go in a user turn, as the API requires.
     *
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private function messages(array $messages): array
    {
        $out = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'tool') {
                $out[] = ['role' => 'user', 'content' => array_map(fn (array $r) => [
                    'type' => 'tool_result',
                    'toolUseID' => $r['id'],
                    'content' => $r['content'],
                    'isError' => (bool) $r['is_error'],
                ], $m['results'])];
            } elseif ($m['role'] === 'assistant') {
                if (! empty($m['raw'])) {
                    $out[] = ['role' => 'assistant', 'content' => $m['raw']];
                } elseif (trim((string) $m['content']) !== '') {
                    $out[] = ['role' => 'assistant', 'content' => (string) $m['content']];
                }
            } else {
                $out[] = ['role' => 'user', 'content' => (string) $m['content']];
            }
        }

        return $out;
    }

    private function client(): Client
    {
        return $this->client ??= new Client(
            apiKey: (string) config('ai.api_key'),
            requestOptions: ['timeout' => (float) config('ai.timeout'), 'maxRetries' => 2],
        );
    }
}
