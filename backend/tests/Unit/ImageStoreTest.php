<?php

namespace Tests\Unit;

use App\Support\ImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesImages;
use Tests\TestCase;

// tracker-2-phase2-extras, requirements 7.2 and 7.5.
class ImageStoreTest extends TestCase
{
    use MakesImages;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_large_image_is_resized_to_512_and_stored_under_a_random_name(): void
    {
        $path = (new ImageStore)->store($this->imageUpload('png', 1200, 800), 'contact-photos');

        Storage::disk('local')->assertExists($path);
        $this->assertMatchesRegularExpression('#^contact-photos/[A-Za-z0-9]{40}\.png$#', $path);
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame(512, $w);
        $this->assertSame(341, $h);
    }

    public function test_small_image_is_not_enlarged(): void
    {
        $path = (new ImageStore)->store($this->imageUpload('jpeg', 100, 50), 'p');

        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([100, 50], [$w, $h]);
    }

    public function test_exif_and_appended_payload_do_not_survive_re_encoding(): void
    {
        $bytes = $this->imageBytes('jpeg').'<?php echo "pwned"; ?>';
        [, $data] = (new ImageStore)->encode($bytes);

        $this->assertStringNotContainsString('pwned', $data);
    }

    public function test_content_decides_the_type_not_the_file_name(): void
    {
        $file = UploadedFile::fake()->createWithContent('evil.png', '<?php echo 1;');

        $this->expectException(ValidationException::class);
        (new ImageStore)->store($file, 'p');
    }

    public function test_gif_and_corrupt_images_are_rejected(): void
    {
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        foreach ([$gif, substr($this->imageBytes('png'), 0, 40), ''] as $bytes) {
            try {
                (new ImageStore)->encode($bytes);
                $this->fail('Expected rejection');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('photo', $e->errors());
            }
        }
    }

    public function test_delete_ignores_null_and_removes_files(): void
    {
        $store = new ImageStore;
        $path = $store->store($this->imageUpload(), 'p');
        $store->delete(null);
        $store->delete($path);

        Storage::disk('local')->assertMissing($path);
    }
}
