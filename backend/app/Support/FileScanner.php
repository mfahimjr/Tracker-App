<?php

namespace App\Support;

/** Hook for a virus scanner (tracker-2-phase4-directories, requirement 3.7). */
interface FileScanner
{
    /**
     * @return string|null the threat name, or null when the file is clean
     */
    public function scan(string $path, string $name): ?string;
}
