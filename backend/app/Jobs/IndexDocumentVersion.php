<?php

namespace App\Jobs;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\DocumentVersion;
use App\Support\Ai\Chunker;
use App\Support\Ai\ExtractionFailed;
use App\Support\Ai\TextExtractor;
use App\Support\DocumentStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Extracts, chunks and stores the text of one Version (tracker-2-phase4-ai, requirements 2.1 to 2.4). Queued
 * after the upload commits, so uploads never wait for it. Unreadable files are marked failed with a reason and
 * are not retried; unexpected errors are retried up to three times with backoff.
 */
class IndexDocumentVersion implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public readonly int $versionId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(TextExtractor $extractor, Chunker $chunker, DocumentStore $store): void
    {
        $version = DocumentVersion::query()->find($this->versionId);
        if ($version === null) {
            return;
        }
        if (! TextExtractor::supports($version->mime)) {
            $version->forceFill(['index_status' => 'skipped', 'index_note' => null])->save();

            return;
        }

        $local = null;
        try {
            $local = $this->localCopy($store, $version);
            $text = $extractor->extract($local, $version->mime);
        } catch (ExtractionFailed $e) {
            $version->forceFill(['index_status' => 'failed', 'index_note' => mb_substr($e->getMessage(), 0, 200)])->save();

            return;
        } finally {
            if ($local !== null) {
                @unlink($local);
            }
        }

        $chunks = $text === '' ? [] : $chunker->split($text);
        DB::transaction(function () use ($version, $chunks, $text) {
            DocumentChunk::query()->where('version_id', $version->id)->delete();
            foreach ($chunks as $i => $chunk) {
                DocumentChunk::create([
                    'document_id' => $version->document_id,
                    'version_id' => $version->id,
                    'position' => $i,
                    'text' => $chunk['text'],
                ]);
            }
            $version->forceFill(['index_status' => 'indexed', 'index_note' => $chunks === [] ? 'No text found.' : null])->save();
            // The searchable text of a Document is its current Version's (requirement 2.4).
            Document::withTrashed()->whereKey($version->document_id)->where('current_version_id', $version->id)
                ->update(['text_content' => $text === '' ? null : $text]);
        });
    }

    public function failed(?Throwable $e): void
    {
        DocumentVersion::query()->whereKey($this->versionId)->update(['index_status' => 'failed', 'index_note' => 'Indexing failed. Run ai:reindex to try again.']);
    }

    /** A temporary local copy, so extraction works the same on a local or an S3 compatible disk. */
    private function localCopy(DocumentStore $store, DocumentVersion $version): string
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'idx');
        $in = $store->disk()->readStream($version->disk_path);
        if (! is_resource($in)) {
            @unlink($tmp);
            throw new ExtractionFailed('The stored file is missing.');
        }
        $out = fopen($tmp, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        return $tmp;
    }
}
