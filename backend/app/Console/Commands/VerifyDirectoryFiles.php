<?php

namespace App\Console\Commands;

use App\Models\DocumentVersion;
use App\Support\DocumentStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * tracker-2-phase4-directories, requirement 9.7. Compares each stored file with its recorded SHA-256 and lists
 * the mismatches and missing files. Exit code 1 when anything is wrong.
 */
#[Signature('directories:verify')]
#[Description('Check stored Directories files against their recorded SHA-256')]
class VerifyDirectoryFiles extends Command
{
    public function handle(DocumentStore $store): int
    {
        $disk = $store->disk();
        $checked = 0;
        $problems = [];

        DocumentVersion::query()->orderBy('id')->each(function (DocumentVersion $version) use ($disk, &$checked, &$problems) {
            $checked++;
            if (! $disk->exists($version->disk_path)) {
                $problems[] = [$version->document_id, $version->number, 'missing'];

                return;
            }
            $stream = $disk->readStream($version->disk_path);
            $context = hash_init('sha256');
            if (is_resource($stream)) {
                hash_update_stream($context, $stream);
                fclose($stream);
            }
            if (! hash_equals($version->sha256, hash_final($context))) {
                $problems[] = [$version->document_id, $version->number, 'hash mismatch'];
            }
        });

        // The listing names documents and versions, never storage paths.
        if ($problems !== []) {
            $this->table(['Document', 'Version', 'Problem'], $problems);
            $this->error(count($problems)." of {$checked} file(s) failed verification.");

            return self::FAILURE;
        }
        $this->info("All {$checked} file(s) match their recorded hash.");

        return self::SUCCESS;
    }
}
