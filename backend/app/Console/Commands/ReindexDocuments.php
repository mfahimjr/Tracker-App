<?php

namespace App\Console\Commands;

use App\Jobs\IndexDocumentVersion;
use App\Models\Document;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:reindex {--failed : Only Versions that failed or are still pending}')]
#[Description('Queue text extraction and chunking again for the current Version of every document')]
class ReindexDocuments extends Command
{
    /** tracker-2-phase4-ai, requirement 2.7. Trashed documents are included, so a restore needs no re-index. */
    public function handle(): int
    {
        $queued = 0;
        Document::withTrashed()->whereNotNull('current_version_id')
            ->when($this->option('failed'), fn ($q) => $q->whereHas('currentVersion', fn ($v) => $v->whereIn('index_status', ['failed', 'pending'])))
            ->select(['id', 'current_version_id'])
            ->chunkById(200, function ($documents) use (&$queued) {
                foreach ($documents as $document) {
                    IndexDocumentVersion::dispatch((int) $document->current_version_id);
                    $queued++;
                }
            });
        $this->info("Queued {$queued} document(s) for indexing.");

        return self::SUCCESS;
    }
}
