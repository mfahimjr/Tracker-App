<?php

namespace App\Console\Commands;

use App\Support\DirectoryTrash;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('directories:purge')]
#[Description('Permanently delete Directories items that have been in the Trash longer than the retention period')]
class PurgeDirectoryTrash extends Command
{
    public function handle(DirectoryTrash $trash): int
    {
        $result = $trash->purgeExpired();
        $this->info("Purged {$result['folders']} folder(s) and {$result['documents']} file(s).");

        return self::SUCCESS;
    }
}
