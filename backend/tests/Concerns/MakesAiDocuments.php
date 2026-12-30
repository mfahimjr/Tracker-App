<?php

namespace Tests\Concerns;

use App\Jobs\IndexDocumentVersion;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Stored documents with real content for the AI tests. Storing a Version queues indexing, which runs at once
 * on the sync test queue, so the chunks exist when this returns. Call Storage::fake() in the test first.
 */
trait MakesAiDocuments
{
    protected function storedDocument(Folder $folder, string $name, string $content, string $mime = 'text/plain', ?User $by = null): Document
    {
        $document = Document::create(['folder_id' => $folder->id, 'name' => $name, 'created_by' => $by?->id]);
        $this->addVersion($document, $content, $mime, $by);

        return $document->refresh();
    }

    protected function addVersion(Document $document, string $content, string $mime = 'text/plain', ?User $by = null): DocumentVersion
    {
        $path = 'directories/test/'.Str::ulid();
        Storage::disk(config('directories.disk'))->put($path, $content);
        $number = (int) DocumentVersion::where('document_id', $document->id)->max('number') + 1;
        $version = DocumentVersion::create([
            'document_id' => $document->id, 'number' => $number, 'disk_path' => $path, 'size' => strlen($content),
            'mime' => $mime, 'sha256' => hash('sha256', $content), 'uploaded_by' => $by?->id,
        ]);
        $document->forceFill(['current_version_id' => $version->id])->save();
        // Indexing ran when the row was created, before the Version became current; run it again as current.
        dispatch_sync(new IndexDocumentVersion($version->id));

        return $version->refresh();
    }

    /** A DOCX with one paragraph per string, or with a raw document.xml body. */
    protected function docxBytes(array $paragraphs, ?string $rawXml = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $body = implode('', array_map(fn ($p) => '<w:p><w:r><w:t>'.htmlspecialchars($p).'</w:t></w:r></w:p>', $paragraphs));
        $zip->addFromString('word/document.xml', $rawXml ?? '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'</w:body></w:document>');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }
}
