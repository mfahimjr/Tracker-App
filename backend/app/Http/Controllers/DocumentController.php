<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchDocumentsRequest;
use App\Http\Requests\UpdateDocumentRequest;
use App\Http\Requests\UploadDocumentsRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\DocumentTag;
use App\Models\Folder;
use App\Support\DirectoryAccess;
use App\Support\DirectoryTrash;
use App\Support\DocumentQuery;
use App\Support\NameRules;
use App\Support\UploadBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * tracker-2-phase4-directories, requirements 3, 6 and 7.
 */
class DocumentController extends Controller
{
    /** Search across every folder the user may view (requirement 7). */
    public function index(SearchDocumentsRequest $request, DocumentQuery $documents): AnonymousResourceCollection
    {
        return $this->paged($request, $documents->build($request->user(), $request->validated()));
    }

    public function forFolder(SearchDocumentsRequest $request, Folder $folder, DocumentQuery $documents): AnonymousResourceCollection
    {
        $this->authorize('view', $folder);
        $filters = ['folder_id' => $folder->id, 'recursive' => false] + $request->validated();

        return $this->paged($request, $documents->build($request->user(), $filters));
    }

    /** One status per file, so a bad file does not stop the others (requirements 3.2, 3.3). */
    public function store(UploadDocumentsRequest $request, Folder $folder, UploadBatch $batch): JsonResponse
    {
        $meta = ['project_id' => $request->integer('project_id') ?: null];

        return response()->json(['results' => $batch->run($request, $folder, $request->user(), $meta)]);
    }

    public function show(Document $document): DocumentResource
    {
        $this->authorize('view', $document);

        return new DocumentResource($document->load(['currentVersion.uploader:id,name', 'tags']));
    }

    public function update(UpdateDocumentRequest $request, Document $document): DocumentResource
    {
        $before = $document->only(['name', 'description', 'project_id']);
        if ($request->has('name')) {
            $document->name = $request->validated('name');
        }
        if ($request->has('description')) {
            $document->description = $request->validated('description');
        }
        if ($request->has('project_id')) {
            $document->project_id = $request->validated('project_id');
        }
        $document->save();
        if ($request->has('tags')) {
            $tags = NameRules::tags($request->validated('tags'));
            $document->tags()->whereNotIn('tag', $tags)->delete();
            foreach (array_diff($tags, $document->tags()->pluck('tag')->all()) as $tag) {
                $document->tags()->create(['tag' => $tag]);
            }
        }
        activity('directories')->causedBy($request->user())->performedOn($document)
            ->withProperties(['before' => $before, 'after' => $document->only(['name', 'description', 'project_id'])])->event('updated')->log('file details changed');

        return new DocumentResource($document->load(['currentVersion.uploader:id,name', 'tags']));
    }

    public function destroy(Request $request, Document $document, DirectoryTrash $trash): JsonResponse
    {
        $this->authorize('edit', $document);
        $trash->trashDocument($document, $request->user());

        return response()->json(['data' => ['documents' => 1]]);
    }

    /** Tags on documents the user may view, most used first, for the tag input (requirement 6.4). */
    public function tags(Request $request, DirectoryAccess $access): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:30']]);
        $term = mb_strtolower(trim((string) $request->query('q', '')));
        $tags = DocumentTag::query()
            ->join('documents', 'documents.id', '=', 'document_tags.document_id')
            ->whereNull('documents.deleted_at')
            ->whereIn('documents.folder_id', $access->visibleFolderIds($request->user()))
            ->when($term !== '', fn ($q) => $q->whereRaw("document_tags.tag LIKE ? ESCAPE '!'", [NameRules::likeTerm($term)]))
            ->selectRaw('document_tags.tag as tag, count(*) as uses')
            ->groupBy('document_tags.tag')->orderByDesc('uses')->orderBy('tag')->limit(20)->get();

        return response()->json(['data' => $tags->map(fn ($t) => ['tag' => $t->tag, 'count' => (int) $t->uses])->all()]);
    }

    private function paged(Request $request, $query): AnonymousResourceCollection
    {
        return DocumentResource::collection($query->paginate((int) $request->query('per_page', 25))->withQueryString());
    }
}
