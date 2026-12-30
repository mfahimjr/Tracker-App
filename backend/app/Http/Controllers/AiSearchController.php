<?php

namespace App\Http\Controllers;

use App\Http\Resources\DocumentResource;
use App\Support\Ai\AiManager;
use App\Support\Ai\Prompts;
use App\Support\Ai\Retriever;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * tracker-2-phase4-ai, requirement 4: find documents by describing them, with an optional short answer that
 * cites only the passages returned. With nothing relevant there is no answer, never an invented one.
 */
class AiSearchController extends Controller
{
    public function __invoke(Request $request, Retriever $retriever, AiManager $ai): JsonResponse
    {
        $data = $request->validate([
            'query' => ['required', 'string', 'min:3', 'max:500'],
            'folder_id' => ['nullable', 'integer'],
            'answer' => ['sometimes', 'boolean'],
        ]);
        $user = $request->user();
        $query = trim($data['query']);
        $passages = $retriever->search($user, $query, isset($data['folder_id']) ? (int) $data['folder_id'] : null);
        $demo = $ai->status()['mode'] === 'demo';

        if ($passages === []) {
            return response()->json(['data' => [
                'results' => [], 'answer' => null, 'citations' => [], 'demo' => $demo,
                'message' => 'Nothing relevant was found in the documents you can open.',
            ]]);
        }

        $terms = $retriever->terms($query);
        $citations = [];
        $results = [];
        foreach ($passages as $i => $p) {
            $n = $i + 1;
            $citations[] = [
                'n' => $n, 'document_id' => $p['document']->id, 'name' => $p['document']->name,
                'folder_id' => $p['document']->folder_id, 'folder_path' => $p['folder_path'],
                'version' => $p['version'], 'chunk_id' => $p['chunk_id'], 'snippet' => $this->snippet($p['text'], $terms),
            ];
            // One row per document, at its best passage.
            $results[$p['document']->id] ??= [
                'document' => (new DocumentResource($p['document']))->resolve($request),
                'snippet' => $this->snippet($p['text'], $terms),
                'score' => $p['score'],
                'citation' => $n,
            ];
        }

        $answer = null;
        if ($request->boolean('answer')) {
            $result = $ai->call($user, 'search_answer', fn ($provider) => $provider->complete(
                Prompts::searchAnswer(),
                [['role' => 'user', 'content' => Prompts::searchQuestion($query, $passages)]],
                [],
                ['feature' => 'search_answer', 'max_tokens' => 1024],
            ));
            $answer = $this->keepValidCitations($result->text, count($passages));
            $demo = $result->demo;
        }

        return response()->json(['data' => [
            'results' => array_values($results),
            'answer' => $answer,
            'citations' => $citations,
            'demo' => $demo,
            'message' => null,
        ]]);
    }

    /** Drops any [n] that does not point at a returned passage (Property 3). Empty answers become null. */
    private function keepValidCitations(string $text, int $count): ?string
    {
        $text = preg_replace_callback('/\[(\d+)\]/', fn ($m) => ((int) $m[1] >= 1 && (int) $m[1] <= $count) ? $m[0] : '', $text) ?? '';
        $text = trim($text);

        return $text === '' ? null : $text;
    }

    /**
     * About 300 characters around the first query term.
     *
     * @param  list<string>  $terms
     */
    private function snippet(string $text, array $terms): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $lower = mb_strtolower($text);
        $at = null;
        foreach ($terms as $term) {
            $pos = mb_strpos($lower, $term);
            if ($pos !== false && ($at === null || $pos < $at)) {
                $at = $pos;
            }
        }
        $start = max(0, ($at ?? 0) - 100);
        $snippet = mb_substr($text, $start, 300);

        return ($start > 0 ? '…' : '').$snippet.($start + 300 < mb_strlen($text) ? '…' : '');
    }
}
