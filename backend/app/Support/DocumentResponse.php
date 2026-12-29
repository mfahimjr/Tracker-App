<?php

namespace App\Support;

use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Builds the preview and download responses (tracker-2-phase4-directories, requirements 8.2 to 8.4 and
 * 9.1 to 9.5). The storage path and random name never appear in a header.
 */
class DocumentResponse
{
    public function __construct(private readonly DocumentStore $store) {}

    public function stream(Document $document, DocumentVersion $version, bool $preview): Response
    {
        $disk = $this->store->disk();
        if (! $disk->exists($version->disk_path)) {
            // The path is left out of the log on purpose (requirement 9.5).
            Log::error('Directory file is missing from storage.', ['document_id' => $document->id, 'version_id' => $version->id]);
            abort(Response::HTTP_NOT_FOUND);
        }

        $inline = $preview && in_array($version->mime, (array) config('directories.inline'), true);
        $contentType = str_starts_with($version->mime, 'text/') ? 'text/plain; charset=utf-8' : $version->mime;
        $headers = [
            'Content-Type' => $inline ? $contentType : $version->mime,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
                $document->name,
                NameRules::asciiFallback($document->name),
            ),
            'Content-Length' => (string) $version->size,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($inline) {
            $headers['Content-Security-Policy'] = 'sandbox';
        }

        return new StreamedResponse(function () use ($disk, $version) {
            $stream = $disk->readStream($version->disk_path);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, Response::HTTP_OK, $headers);
    }
}
