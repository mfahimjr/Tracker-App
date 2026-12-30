<?php

namespace App\Support\Ai\Tools;

use App\Models\User;
use App\Support\Ai\Retriever;

/** Passages from documents the user may open, through the same Retriever as AI search (requirement 3). */
class SearchDocuments implements AiTool
{
    public function __construct(private readonly Retriever $retriever) {}

    public function name(): string
    {
        return 'search_documents';
    }

    public function description(): string
    {
        return 'Search the text of documents the user can open. Returns numbered passages with their file and folder; cite them as [n].';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => [
            'query' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 300],
        ], 'required' => ['query'], 'additionalProperties' => false];
    }

    public function managersOnly(): bool
    {
        return false;
    }

    public function run(User $user, array $input): array
    {
        $passages = $this->retriever->search($user, (string) $input['query']);
        if ($passages === []) {
            return ['summary' => 'No relevant passages in the documents you can open.', 'items' => []];
        }

        $items = [];
        $citations = [];
        foreach (array_slice($passages, 0, 5) as $i => $p) {
            $citations[] = [
                'document_id' => $p['document']->id, 'name' => $p['document']->name, 'folder_id' => $p['document']->folder_id,
                'folder_path' => $p['folder_path'], 'version' => $p['version'], 'chunk_id' => $p['chunk_id'],
            ];
            $items[] = [
                'passage' => mb_substr($p['text'], 0, 1200),
                'file' => $p['document']->name,
                'folder' => implode(' / ', $p['folder_path']),
                'label' => $p['document']->name.' ('.implode(' / ', $p['folder_path']).')',
                'cite_key' => $i,
            ];
        }

        return ['summary' => 'Passages found in documents:', 'items' => $items, 'citations' => $citations];
    }
}
