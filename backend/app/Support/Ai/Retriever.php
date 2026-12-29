<?php

namespace App\Support\Ai;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use App\Support\DirectoryAccess;
use App\Support\NameRules;
use Illuminate\Database\Eloquent\Builder;

/**
 * Passages for a question, limited to what the asking user may open (tracker-2-phase4-ai, requirement 3).
 *
 * Visibility is applied in SQL before anything is ranked: only live Documents, only their current Version's
 * Chunks, only in Folders the user may view, and never in Managers-only trees unless `ai.include_finance` is
 * on (Staff never see those trees anyway). Ranking is keyword based: Claude has no embeddings API, so live and
 * demo mode share it. The query is data: wildcards are escaped and nothing in it is interpreted.
 */
class Retriever
{
    private const STOPWORDS = ['the', 'a', 'an', 'and', 'or', 'of', 'to', 'in', 'on', 'for', 'is', 'are', 'was', 'what', 'which',
        'who', 'how', 'do', 'does', 'did', 'i', 'we', 'you', 'my', 'our', 'it', 'this', 'that', 'with', 'about', 'from', 'be',
        'can', 'me', 'find', 'show', 'any', 'there', 'yang', 'dan', 'di', 'ke', 'untuk', 'apa', 'ini', 'itu'];

    public function __construct(private readonly DirectoryAccess $access, private readonly AiManager $ai) {}

    /**
     * Folder ids the user may search with AI.
     *
     * @return list<int>
     */
    public function searchableFolderIds(User $user, ?int $folderId = null): array
    {
        $includeFinance = $this->ai->includeFinance();
        $ids = array_values(array_filter(
            $this->access->visibleFolderIds($user),
            fn (int $id) => $includeFinance || ! $this->access->isRestricted($id),
        ));
        if ($folderId !== null) {
            $ids = in_array($folderId, $ids, true) ? array_values(array_intersect($ids, $this->access->subtreeIds($folderId))) : [];
        }

        return $ids;
    }

    /**
     * @return list<array{chunk_id: int, document: Document, folder_path: list<string>, version: int, text: string, score: float}>
     */
    public function search(User $user, string $query, ?int $folderId = null): array
    {
        $terms = $this->terms($query);
        $folders = $this->searchableFolderIds($user, $folderId);
        if ($terms === [] || $folders === []) {
            return [];
        }

        $candidates = DocumentChunk::query()
            ->join('documents', function ($join) {
                $join->on('documents.id', '=', 'document_chunks.document_id')
                    ->on('documents.current_version_id', '=', 'document_chunks.version_id');
            })
            ->whereNull('documents.deleted_at')
            ->whereIn('documents.folder_id', $folders)
            ->where(function (Builder $q) use ($terms) {
                foreach ($terms as $term) {
                    $like = NameRules::likeTerm($term);
                    $q->orWhereRaw("LOWER(document_chunks.text) LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("LOWER(documents.name) LIKE ? ESCAPE '!'", [$like]);
                }
            })
            ->limit((int) config('ai.retrieval.candidates'))
            ->get(['document_chunks.id', 'document_chunks.document_id', 'document_chunks.text', 'documents.name']);

        $ranked = $this->rank($candidates->all(), $terms);
        $minimum = (float) config('ai.retrieval.min_score');
        $perDocument = [];
        $picked = [];
        foreach ($ranked as $row) {
            if ($row['score'] < $minimum || count($picked) >= (int) config('ai.retrieval.limit')) {
                break;
            }
            $docId = $row['chunk']->document_id;
            if (($perDocument[$docId] = ($perDocument[$docId] ?? 0) + 1) > 3) {
                continue;
            }
            $picked[] = $row;
        }
        if ($picked === []) {
            return [];
        }

        $documents = Document::query()->with(['currentVersion.uploader:id,name', 'tags'])
            ->whereIn('id', array_map(fn ($r) => $r['chunk']->document_id, $picked))->get()->keyBy('id');

        return array_values(array_filter(array_map(function (array $row) use ($documents) {
            $document = $documents->get($row['chunk']->document_id);

            return $document === null ? null : [
                'chunk_id' => (int) $row['chunk']->id,
                'document' => $document,
                'folder_path' => $this->access->path($document->folder_id),
                'version' => (int) $document->currentVersion?->number,
                'text' => (string) $row['chunk']->text,
                'score' => round($row['score'], 3),
            ];
        }, $picked)));
    }

    /**
     * Lower-case words of at least two characters, without stop words, at most eight.
     *
     * @return list<string>
     */
    public function terms(string $query): array
    {
        $words = preg_split('/[^\p{L}\p{N}%_\-]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, fn (string $w) => mb_strlen($w) >= 2 && ! in_array($w, self::STOPWORDS, true));

        return array_slice(array_values(array_unique($words)), 0, 8);
    }

    /**
     * Scores between 0 and 1: share of query terms present, weighted with a BM25 style term score and a small
     * bonus for terms in the file name.
     *
     * @param  list<DocumentChunk>  $chunks
     * @param  list<string>  $terms
     * @return list<array{chunk: DocumentChunk, score: float}>
     */
    private function rank(array $chunks, array $terms): array
    {
        if ($chunks === []) {
            return [];
        }
        $texts = array_map(fn ($c) => mb_strtolower((string) $c->text), $chunks);
        $names = array_map(fn ($c) => mb_strtolower((string) $c->name), $chunks);
        $lengths = array_map(fn ($t) => max(1, str_word_count($t)), $texts);
        $average = array_sum($lengths) / count($lengths);
        $n = count($chunks);
        $df = [];
        foreach ($terms as $term) {
            $df[$term] = count(array_filter($texts, fn ($t) => str_contains($t, $term)));
        }

        $raw = [];
        foreach ($chunks as $i => $chunk) {
            $bm25 = 0.0;
            $present = 0;
            foreach ($terms as $term) {
                $tf = substr_count($texts[$i], $term);
                $inName = str_contains($names[$i], $term);
                if ($tf > 0 || $inName) {
                    $present++;
                }
                if ($tf > 0) {
                    $idf = log(1 + ($n - $df[$term] + 0.5) / ($df[$term] + 0.5));
                    $bm25 += $idf * ($tf * 2.2) / ($tf + 1.2 * (0.25 + 0.75 * $lengths[$i] / $average));
                }
                if ($inName) {
                    $bm25 += 0.5;
                }
            }
            $raw[] = ['chunk' => $chunk, 'coverage' => $present / count($terms), 'bm25' => $bm25];
        }
        $max = max(array_column($raw, 'bm25')) ?: 1.0;
        $scored = array_map(fn ($r) => ['chunk' => $r['chunk'], 'score' => 0.6 * $r['coverage'] + 0.4 * ($r['bm25'] / $max)], $raw);
        usort($scored, fn ($a, $b) => [$b['score'], $a['chunk']->id] <=> [$a['score'], $b['chunk']->id]);

        return $scored;
    }
}
