<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// tracker-2-phase2-extras, requirement 7.2 and 7.5. Sniffs the real type from the bytes, decodes with
// GD, shrinks to at most 512 px on the long edge and re-encodes, which drops EXIF and any appended
// payload. Reusable for the profile photo.
class ImageStore
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MAX_EDGE = 512;

    /** Refuses decompression bombs before GD allocates the bitmap. */
    private const MAX_SOURCE_PIXELS = 40_000_000;

    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(private readonly string $disk = 'local') {}

    /**
     * Validate, re-encode and write to the private disk under a random name.
     *
     * @throws ValidationException with a `$field` error when the file is not an acceptable image
     */
    public function store(UploadedFile $file, string $directory, string $field = 'photo'): string
    {
        $bytes = $file->getRealPath() ? (string) file_get_contents($file->getRealPath()) : '';
        [$extension, $data] = $this->encode($bytes, $field);

        $path = trim($directory, '/').'/'.Str::random(40).'.'.$extension;
        if (! Storage::disk($this->disk)->put($path, $data)) {
            throw new \RuntimeException('The image could not be stored.');
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk($this->disk)->delete($path);
        }
    }

    /**
     * @return array{0: string, 1: string} extension and encoded bytes
     *
     * @throws ValidationException
     */
    public function encode(string $bytes, string $field = 'photo'): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            $this->reject($field, strlen($bytes) > self::MAX_BYTES ? 'The photo must not be larger than 2 MB.' : 'The photo could not be read.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
        if (! isset(self::TYPES[$mime])) {
            $this->reject($field, 'The photo must be a JPEG, PNG or WebP image.');
        }

        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_SOURCE_PIXELS) {
            $this->reject($field, 'The photo is corrupt or too large to process.');
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            $this->reject($field, 'The photo is corrupt or too large to process.');
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_EDGE / max($width, $height));
        $target = $source;
        if ($scale < 1) {
            $resized = imagescale($source, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
            if ($resized !== false) {
                $target = $resized;
            }
        }

        imagealphablending($target, false);
        imagesavealpha($target, true);

        ob_start();
        $ok = match ($mime) {
            'image/jpeg' => imagejpeg($target, null, 85),
            'image/png' => imagepng($target, null, 6),
            default => imagewebp($target, null, 85),
        };
        $data = (string) ob_get_clean();

        if (! $ok || $data === '') {
            $this->reject($field, 'The photo could not be processed.');
        }

        return [self::TYPES[$mime], $data];
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
