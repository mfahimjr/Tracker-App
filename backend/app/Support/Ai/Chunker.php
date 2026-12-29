<?php

namespace App\Support\Ai;

/**
 * Splits text into passages for retrieval (tracker-2-phase4-ai, requirement 2.2). Each passage has a core of
 * `min` to `max` words, ending at a paragraph break when one falls in that range, and is prefixed with the last
 * `overlap` words of the previous core for context. The cores, joined, are the whole text (Property 7).
 */
class Chunker
{
    /**
     * @return list<array{text: string, core: string}>
     */
    public function split(string $text): array
    {
        ['min_words' => $min, 'max_words' => $max, 'overlap' => $overlap] = config('ai.chunk');

        $words = [];
        $paragraphEnds = [];
        foreach (preg_split('/\n\s*\n/u', trim($text)) ?: [] as $paragraph) {
            $tokens = preg_split('/\s+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($tokens === []) {
                continue;
            }
            array_push($words, ...$tokens);
            $paragraphEnds[count($words) - 1] = true;
        }

        $chunks = [];
        $count = count($words);
        for ($start = 0; $start < $count; $start = $end) {
            $end = min($start + $max, $count);
            if ($end < $count) {
                for ($i = $end - 1; $i >= $start + $min - 1; $i--) {
                    if (isset($paragraphEnds[$i])) {
                        $end = $i + 1;
                        break;
                    }
                }
            }
            $from = max(0, $start - $overlap);
            $chunks[] = [
                'text' => implode(' ', array_slice($words, $from, $end - $from)),
                'core' => implode(' ', array_slice($words, $start, $end - $start)),
            ];
        }

        return $chunks;
    }
}
