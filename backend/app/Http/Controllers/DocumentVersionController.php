<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadVersionRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\DocumentVersionResource;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Support\DocumentStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * tracker-2-phase4-directories, requirement 4. Routes use scoped bindings, so a version of another document is a 404.
 */
class DocumentVersionController extends Controller
{
    public function index(Document $document): AnonymousResourceCollection
    {
        $this->authorize('view', $document);

        return DocumentVersionResource::collection($document->versions()->with(['uploader:id,name', 'document:id,current_version_id'])->get());
    }

    public function store(UploadVersionRequest $request, Document $document, DocumentStore $store): JsonResponse
    {
        $store->store($request->file('file'), $document->folder, $request->user(), $document);

        return (new DocumentResource($document->refresh()->load(['currentVersion.uploader:id,name', 'tags'])))
            ->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** Copies an earlier Version into a new one (requirement 4.2). */
    public function restore(Request $request, Document $document, DocumentVersion $version, DocumentStore $store): JsonResponse
    {
        $this->authorize('manage', $document);
        $store->restore($document, $version, $request->user());

        return (new DocumentResource($document->refresh()->load(['currentVersion.uploader:id,name', 'tags'])))
            ->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
