<?php

namespace App\Support;

/** The default scanner: accepts every file. */
class NullScanner implements FileScanner
{
    public function scan(string $path, string $name): ?string
    {
        return null;
    }
}
