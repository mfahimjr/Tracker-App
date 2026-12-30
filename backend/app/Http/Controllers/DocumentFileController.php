<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Support\DocumentResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * tracker-2-phase4-directories, requirements 8 and 9. The file is served only after the policy check, from the
 * private disk, and never through a public URL.
 */
class DocumentFileController extends Controller
{
    public function preview(Document $document, DocumentResponse $files): Response
    {
        $this->authorize('view', $document);

        return $files->stream($document, $this->current($document), true);
    }

    public function download(Request $request, Document $document, DocumentResponse $files): Response
    {
        $this->authorize('view', $document);

        return $this->send($request, $document, $this->current($document), $files);
    }

    public function downloadVersion(Request $request, Document $document, DocumentVersion $version, DocumentResponse $files): Response
    {
        $this->authorize('view', $document);

        return $this->send($request, $document, $version, $files);
    }

    private function send(Request $request, Document $document, DocumentVersion $version, DocumentResponse $files): Response
    {
        activity('directories')->causedBy($request->user())->performedOn($document)
            ->withProperties(['version' => $version->number, 'version_id' => $version->id])->event('downloaded')->log('file downloaded');

        return $files->stream($document, $version, false);
    }

    private function current(Document $document): DocumentVersion
    {
        return $document->currentVersion ?? abort(Response::HTTP_NOT_FOUND);
    }
}
