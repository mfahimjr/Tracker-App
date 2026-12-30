<?php

namespace Tests\Concerns;

use Illuminate\Http\UploadedFile;

trait MakesImages
{
    /** Real image bytes of the given type (png, jpeg or webp). */
    protected function imageBytes(string $type = 'png', int $width = 64, int $height = 64): string
    {
        $img = imagecreatetruecolor($width, $height);
        imagefilledrectangle($img, 0, 0, $width, $height, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        match ($type) {
            'jpeg' => imagejpeg($img),
            'webp' => imagewebp($img),
            default => imagepng($img),
        };

        return (string) ob_get_clean();
    }

    protected function imageUpload(string $type = 'png', int $width = 64, int $height = 64, string $name = 'photo'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name.'.'.($type === 'jpeg' ? 'jpg' : $type), $this->imageBytes($type, $width, $height));
    }
}
