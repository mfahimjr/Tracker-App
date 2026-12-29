<?php

namespace App\Support\Ai;

use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantProposal;
use App\Models\User;
use App\Support\Ai\Tools\AiTool;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One Assistant turn (tracker-2-phase4-ai, requirements 5.2, 5.3, 5.5, 6.2 to 6.6 and 7.2).
 *
 * The model sees the last 20 messages as text, the Tools for this user, and propose_action. At most five Tool
 * calls run per message; each runs as the asking user, its arguments checked against the schema first.
 * Unknown Tools and bad arguments get an error result, which still counts toward the cap. Tool output goes
 * back inside a <data> section, capped at 8,000 characters per message in total. propose_action only stores
 * a Proposal for the user to confirm: no Tool can write.
 */
class AssistantLoop
{
    /** Provider rounds per message: enough for five Tool calls plus the final answer. */
    private const MAX_ROUNDS = 7;

    public function __construct(private readonly AiManager $ai, private readonly ToolRegistry $registry) {}

    /**
     * @return array{message: AssistantMessage, proposals: list<AssistantProposal>}
     *
     * @throws AiUnavailable
     */
    public function respond(User $user, AssistantConversation $conversation, string $content): array
    {
        $question = $conversation->messages()->create(['role' => 'user', 'content' => $content]);
        if ($conversation->messages()->count() === 1) {
            $conversation->forceFill(['title' => mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $content) ?? $content), 0, 60, '…')])->save();
        }

        $tools = $this->registry->for($user);
        $definitions = $this->registry->definitions($tools);
        // Built once per message, so every round of this turn sends the same system prompt.
        $system = Prompts::assistant($user->name, (string) $user->getRoleNames()->first());
        $messages = $conversation->messages()->reorder()->orderByDesc('id')
            ->limit((int) config('ai.assistant.context_messages'))->get(['role', 'content'])->reverse()
            ->map(fn (AssistantMessage $m) => ['role' => $m->role, 'content' => $m->content])->values()->all();

        $calls = 0;
        $budget = (int) config('ai.assistant.max_tool_chars');
        $citations = [];
        $drafts = [];
        $demo = false;
        $text = '';

        try {
            for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
                $result = $this->ai->call($user, 'assistant', fn (AiProvider $p) => $p->complete($system, $messages, $definitions, ['feature' => 'assistant']));
                $demo = $demo || $result->demo;
                $text = $result->text;
                if ($result->toolCalls === []) {
                    break;
                }

                $messages[] = ['role' => 'assistant', 'content' => $result->text, 'tool_calls' => $result->toolCalls, 'raw' => $result->raw];
                $results = [];
                foreach ($result->toolCalls as $call) {
                    // Every tool call needs a result, so calls past the cap get an error instead of running.
                    if (++$calls > (int) config('ai.assistant.max_tool_calls')) {
                        $results[] = $this->error($call, 'The tool call limit for this message is reached. Answer with what you have.');

                        continue;
                    }
                    [$payload, $isError] = $this->run($user, $tools, $call, $citations, $drafts);
                    $json = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (mb_strlen($json) > $budget) {
                        $json = $budget > 200 ? mb_substr($json, 0, $budget).'… (truncated)' : '{"error":"The result size limit for this message is reached."}';
                    }
                    $budget = max(0, $budget - mb_strlen($json));
                    $results[] = ['id' => $call['id'], 'content' => Prompts::data('tool:'.$call['name'], $json), 'is_error' => $isError];
                }
                $messages[] = ['role' => 'tool', 'results' => $results];

                if ($round === self::MAX_ROUNDS - 1) {
                    $text = $text !== '' ? $text : 'I could not finish that in one go. Try asking about one thing at a time.';
                }
            }
        } catch (AiUnavailable $e) {
            // Nothing of the failed turn is kept; the Frontend keeps the text in the input for a retry.
            $question->delete();
            throw $e;
        }

        $text = trim($text) !== '' ? trim($text) : 'I do not have information to answer that.';
        $used = $this->citedOnly($text, $citations);

        return DB::transaction(function () use ($conversation, $user, $text, $used, $demo, $drafts) {
            $message = $conversation->messages()->create(['role' => 'assistant', 'content' => $text, 'citations' => $used, 'demo' => $demo]);
            $proposals = [];
            foreach ($drafts as $draft) {
                $proposals[] = AssistantProposal::create([
                    'user_id' => $user->id,
                    'conversation_id' => $conversation->id,
                    'message_id' => $message->id,
                    'type' => $draft['type'],
                    'params' => $draft['params'],
                    'status' => 'open',
                    'expires_at' => now()->addMinutes((int) config('ai.proposal_minutes')),
                ]);
            }
            $conversation->touch();

            return ['message' => $message, 'proposals' => $proposals];
        });
    }

    /**
     * Runs one call and reports [payload, isError]. Never throws for bad input from the provider.
     *
     * @param  array<string, AiTool>  $tools
     * @param  array{id: string, name: string, input: array<string, mixed>}  $call
     * @param  list<array<string, mixed>>  $citations
     * @param  list<array{type: string, params: array<string, mixed>}>  $drafts
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function run(User $user, array $tools, array $call, array &$citations, array &$drafts): array
    {
        $input = is_array($call['input']) ? $call['input'] : [];

        if ($call['name'] === ToolRegistry::PROPOSE) {
            $type = is_string($input['type'] ?? null) ? $input['type'] : '';
            $params = is_array($input['params'] ?? null) ? $input['params'] : [];
            if ($error = ProposalTypes::error($type, $params)) {
                return [['error' => $error], true];
            }
            $drafts[] = ['type' => $type, 'params' => $params];

            return [['proposal' => ['type' => $type, 'status' => 'waiting for the user to confirm']], false];
        }

        $tool = $tools[$call['name']] ?? null;
        if ($tool === null) {
            return [['error' => 'Unknown tool. Use only the tools listed.'], true];
        }
        if ($error = SchemaValidator::error($input, $tool->schema())) {
            return [['error' => $error], true];
        }

        try {
            $result = $tool->run($user, $input);
        } catch (Throwable $e) {
            report($e);

            return [['error' => 'That lookup failed.'], true];
        }

        // Number document passages across the whole message, so [n] in the answer is unambiguous.
        foreach ($result['citations'] ?? [] as $i => $citation) {
            $n = count($citations) + 1;
            $citations[] = ['n' => $n] + $citation;
            $result['items'][$i]['cite'] = $n;
            unset($result['items'][$i]['cite_key']);
        }
        unset($result['citations']);

        return [$result, false];
    }

    /**
     * The citations the answer refers to as [n]; all of them when it refers to none.
     *
     * @param  list<array<string, mixed>>  $citations
     * @return list<array<string, mixed>>
     */
    private function citedOnly(string $text, array $citations): array
    {
        preg_match_all('/\[(\d+)\]/', $text, $m);
        $refs = array_map('intval', $m[1]);
        $used = array_values(array_filter($citations, fn (array $c) => in_array($c['n'], $refs, true)));

        return $used === [] ? $citations : $used;
    }

    /** @param  array{id: string, name: string}  $call */
    private function error(array $call, string $message): array
    {
        return ['id' => $call['id'], 'content' => Prompts::data('tool:'.$call['name'], (string) json_encode(['error' => $message])), 'is_error' => true];
    }
}
