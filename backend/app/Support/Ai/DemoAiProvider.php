<?php

namespace App\Support\Ai;

use Carbon\CarbonImmutable;

/**
 * Deterministic, offline stand-in for a model (tracker-2-phase4-ai, requirements 1.4 and 1.5). The same input
 * always gives the same output, nothing leaves the server, and every result is flagged demo.
 *
 * The Assistant picks Tools from keywords in the question and then lists what they returned. Document answers
 * quote the passages they were given. Meeting summaries take sentences from the transcript.
 */
class DemoAiProvider implements AiProvider
{
    /** Keyword patterns to the Tool they call, checked in this order. */
    private const INTENTS = [
        'my_leave_balance' => '/\b(leave balance|leave left|how much leave|annual leave|baki cuti)\b/',
        'team_on_leave' => '/\b(on leave|who is away|who\'s away|out of office|bercuti)\b/',
        'list_my_action_items' => '/\b(action items?|my tasks?|to ?do|tugasan)\b/',
        'upcoming_events' => '/\b(calendar|upcoming|this week|next week|schedule|events?|meetings?)\b/',
        'list_invoices' => '/\b(invoices?|overdue|outstanding|unpaid)\b/',
        'finance_overview' => '/\b(finance|cash ?flow|revenue|collected)\b/',
        'list_projects' => '/\b(projects?|projek)\b/',
        'search_documents' => '/\b(documents?|files?|policy|policies|sop|handbook|guide|find|search|dokumen)\b/',
    ];

    public function mode(): string
    {
        return 'demo';
    }

    public function complete(string $system, array $messages, array $tools = [], array $options = []): AiResult
    {
        $feature = $options['feature'] ?? 'assistant';
        $last = end($messages) ?: ['role' => 'user', 'content' => ''];
        $chars = strlen($system) + array_sum(array_map(fn ($m) => strlen(json_encode($m) ?: ''), $messages));

        $result = match ($feature) {
            'search_answer' => $this->answer((string) ($last['content'] ?? '')),
            'meeting_summary' => $this->summary((string) ($last['content'] ?? '')),
            default => $this->assistant($last, $messages, array_column($tools, 'name')),
        };

        return new AiResult($result['text'], $result['tool_calls'] ?? [], intdiv($chars, 4), intdiv(strlen($result['text']), 4), true);
    }

    public function embed(array $texts): ?array
    {
        return null;
    }

    public function transcribe(string $path): string
    {
        throw new AiUnavailable('Audio transcription is not available in demo mode. Paste the transcript instead.', 422);
    }

    /**
     * @param  array<string, mixed>  $last
     * @param  list<array<string, mixed>>  $messages
     * @param  list<string>  $available
     * @return array{text: string, tool_calls?: list<array{id: string, name: string, input: array<string, mixed>}>}
     */
    private function assistant(array $last, array $messages, array $available): array
    {
        if (($last['role'] ?? '') === 'tool') {
            return ['text' => $this->describeResults($last['results'] ?? [])];
        }

        $question = mb_strtolower(trim((string) ($last['content'] ?? '')));
        $calls = [];

        if (in_array('propose_action', $available, true) && preg_match('/^(please )?remind me (to )?(.+)$/u', $question, $m)) {
            $when = CarbonImmutable::now(config('app.display_timezone'))->addDay()->setTime(9, 0);
            $calls[] = $this->call(0, 'propose_action', ['type' => 'create_reminder', 'params' => [
                'text' => mb_substr(rtrim($m[3], '.?! '), 0, 500), 'remind_at' => $when->format('Y-m-d\TH:i'),
            ]]);
        } else {
            foreach (self::INTENTS as $tool => $pattern) {
                if (in_array($tool, $available, true) && preg_match($pattern, $question)) {
                    $calls[] = $this->call(count($calls), $tool, $tool === 'search_documents' ? ['query' => mb_substr($question, 0, 200)] : []);
                }
                if (count($calls) >= 2) {
                    break;
                }
            }
        }

        if ($calls === []) {
            return ['text' => "I can look up your projects, action items, leave balance, who is on leave, upcoming events and documents, and suggest reminders for you to confirm.\n\nTry \"What are my action items?\" or \"Remind me to send the report\"."];
        }

        return ['text' => '', 'tool_calls' => $calls];
    }

    /**
     * Lists what each Tool returned, using the `label` of each item.
     *
     * @param  list<array{id: string, content: string, is_error: bool}>  $results
     */
    private function describeResults(array $results): string
    {
        $parts = [];
        foreach ($results as $result) {
            // Tool output arrives inside a <data> section.
            $data = json_decode(preg_replace('/^<data[^>]*>\n|\n<\/data>$/', '', $result['content']) ?? '', true);
            if ($result['is_error'] || ! is_array($data)) {
                $parts[] = 'I could not get that information.';

                continue;
            }
            if (isset($data['proposal'])) {
                $parts[] = 'I have prepared this for you to confirm below. Nothing is saved until you confirm it.';

                continue;
            }
            $lines = [(string) ($data['summary'] ?? 'Here is what I found.')];
            foreach (array_slice($data['items'] ?? [], 0, 8) as $item) {
                $lines[] = '- '.($item['label'] ?? '');
            }
            if (($data['items'] ?? []) === [] && ! isset($data['summary'])) {
                $lines = ['I found nothing matching that.'];
            }
            $parts[] = implode("\n", $lines);
        }

        return implode("\n\n", $parts);
    }

    /** Quotes the sentence of up to three passages that shares most words with the question, citing them by number. */
    private function answer(string $content): array
    {
        preg_match_all('/^\[(\d+)\] [^\n]*\n(.+?)(?=\n\[\d+\] |\n<\/data>|\z)/ms', $content, $matches, PREG_SET_ORDER);
        if ($matches === []) {
            return ['text' => ''];
        }
        $question = preg_match('/\nQuestion: (.*)\z/s', $content, $q) ? mb_strtolower($q[1]) : '';
        $terms = array_filter(preg_split('/[^\p{L}\p{N}]+/u', $question) ?: [], fn ($w) => mb_strlen($w) > 2);

        $lines = ['These passages look most relevant:'];
        foreach (array_slice($matches, 0, 3) as $m) {
            $lines[] = '- '.$this->bestSentence($m[2], $terms).' ['.$m[1].']';
        }

        return ['text' => implode("\n", $lines)];
    }

    /** @param  array<int, string>  $terms */
    private function bestSentence(string $text, array $terms): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $best = '';
        $bestScore = -1;
        foreach (preg_split('/(?<=[.!?])\s/u', $text) ?: [$text] as $sentence) {
            $lower = mb_strtolower($sentence);
            $score = count(array_filter($terms, fn ($t) => str_contains($lower, $t)));
            if ($score > $bestScore) {
                [$best, $bestScore] = [$sentence, $score];
            }
        }

        return mb_strimwidth($best, 0, 220, '…');
    }

    /** Summary, decisions and action points as JSON, picked from the transcript's sentences. */
    private function summary(string $content): array
    {
        $text = preg_match('/<data[^>]*>(.*)<\/data>/s', $content, $m) ? $m[1] : $content;
        $sentences = array_values(array_filter(array_map('trim', preg_split('/(?<=[.!?])\s+/u', trim($text)) ?: [])));
        $decisions = array_values(array_filter($sentences, fn ($s) => preg_match('/\b(decided|agreed|decision|approve[ds]?)\b/i', $s)));
        $actions = array_values(array_filter($sentences, fn ($s) => preg_match('/\b(will|action|to do|todo|follow up|by (monday|tuesday|wednesday|thursday|friday|next week))\b/i', $s)));

        return ['text' => (string) json_encode([
            'summary' => implode(' ', array_slice($sentences, 0, 3)),
            'decisions' => array_slice($decisions, 0, 5),
            'action_points' => array_map(fn ($s) => ['text' => mb_substr($s, 0, 300), 'owner_hint' => null, 'due' => null], array_slice($actions, 0, 5)),
        ])];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{id: string, name: string, input: array<string, mixed>}
     */
    private function call(int $index, string $name, array $input): array
    {
        return ['id' => 'demo-'.$index, 'name' => $name, 'input' => $input];
    }
}
