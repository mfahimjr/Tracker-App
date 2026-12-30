<?php

namespace Tests\Concerns;

use App\Support\Ai\AiProvider;
use App\Support\Ai\AiResult;
use App\Support\Ai\AiUnavailable;
use Closure;

/**
 * A provider that replays a script, for driving the Assistant loop in tests (tracker-2-phase4-ai, 10.3).
 * Each step is an AiResult, an AiUnavailable to throw, or a closure given the request. Every request is
 * recorded so tests can check what would have been sent.
 */
class ScriptedAiProvider implements AiProvider
{
    /** @var list<array{system: string, messages: list<array<string, mixed>>, tools: list<array<string, mixed>>, options: array<string, mixed>}> */
    public array $requests = [];

    /** @param  list<AiResult|AiUnavailable|Closure>  $steps */
    public function __construct(private array $steps) {}

    public function mode(): string
    {
        return 'live';
    }

    public function complete(string $system, array $messages, array $tools = [], array $options = []): AiResult
    {
        $this->requests[] = compact('system', 'messages', 'tools', 'options');
        $step = array_shift($this->steps) ?? new AiResult('Done.');
        if ($step instanceof AiUnavailable) {
            throw $step;
        }

        return $step instanceof Closure ? $step($system, $messages, $tools, $options) : $step;
    }

    public function embed(array $texts): ?array
    {
        return null;
    }

    public function transcribe(string $path): string
    {
        throw new AiUnavailable('No transcription.', 422);
    }

    /** Tool results of every tool round, flattened. */
    public function toolResults(): array
    {
        $out = [];
        foreach ($this->requests as $request) {
            foreach ($request['messages'] as $m) {
                if ($m['role'] === 'tool') {
                    array_push($out, ...$m['results']);
                }
            }
        }

        return array_values(array_unique($out, SORT_REGULAR));
    }

    public static function calls(array ...$calls): AiResult
    {
        return new AiResult('', array_map(fn (array $c, int $i) => ['id' => 'call-'.$i.'-'.$c[0], 'name' => $c[0], 'input' => $c[1] ?? []], $calls, array_keys($calls)));
    }
}
