<?php

namespace App\Support;

/**
 * Names of folders and documents (tracker-2-phase4-directories, requirements 1.2 and 6.1), and the
 * sanitising of client file names.
 */
class NameRules
{
    public const MAX = 120;

    public static function clean(string $name): string
    {
        return trim($name);
    }

    /** The error for an invalid (already trimmed) name, or null when it is valid. */
    public static function error(string $name, string $what = 'name'): ?string
    {
        if ($name === '') {
            return "Enter a {$what}.";
        }
        if (mb_strlen($name) > self::MAX) {
            return 'The '.$what.' must not be longer than '.self::MAX.' characters.';
        }
        if (preg_match('/[\/\\\\\p{Cc}]/u', $name) === 1 || ! mb_check_encoding($name, 'UTF-8')) {
            return 'The '.$what.' must not contain slashes or control characters.';
        }

        return null;
    }

    /**
     * Display name for an uploaded file: no path, no control characters, at most 120 characters with the
     * extension kept. Never used as a storage path.
     */
    public static function sanitiseUpload(string $clientName): string
    {
        $name = str_replace('\\', '/', $clientName);
        $name = basename($name);
        $name = preg_replace('/[\p{Cc}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $name) ?? '';
        $name = trim($name, " .\t");
        if ($name === '' || $name === '..') {
            return 'file';
        }
        if (mb_strlen($name) > self::MAX) {
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $suffix = $ext !== '' ? '.'.mb_substr($ext, 0, 10) : '';
            $name = mb_substr($name, 0, self::MAX - mb_strlen($suffix)).$suffix;
        }

        return $name;
    }

    /** ASCII-only fallback for the plain `filename` parameter of Content-Disposition. */
    public static function asciiFallback(string $name): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name) ?? 'file';

        return str_replace(['%', '"', '\\', '/'], '_', $ascii);
    }

    /**
     * Lowercase, trim, drop duplicates and empties (requirement 6.2). Validation of length and count is
     * done by the request.
     *
     * @param  array<int, mixed>  $tags
     * @return list<string>
     */
    public static function tags(array $tags): array
    {
        $out = [];
        foreach ($tags as $tag) {
            $tag = mb_strtolower(trim((string) $tag));
            if ($tag !== '' && ! in_array($tag, $out, true)) {
                $out[] = $tag;
            }
        }

        return $out;
    }

    /** Escapes LIKE wildcards so `%` and `_` match themselves (requirement 7.3). Use with ESCAPE '!'. */
    public static function likeTerm(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
    }
}
