<?php

namespace Tests\Feature\Properties;

use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\MakesImages;
use Tests\TestCase;

class UploadValidationPropertyTest extends TestCase
{
    use CreatesUsers, MakesImages, RefreshDatabase;

    /**
     * Feature: tracker-2-phase2-extras, Property 8: Upload validation is accept/reject symmetric
     *
     * The upload succeeds exactly when the content is JPEG, PNG or WebP, decodes, and is at most 2 MB.
     *
     * Validates: Requirements 7.2, 7.5
     */
    public function test_upload_succeeds_exactly_for_decodable_allowed_images_within_the_size_limit(): void
    {
        Storage::fake('local');
        $manager = $this->userWithRole('Admin');
        $contact = Contact::factory()->create();

        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        $png = $this->imageBytes('png');
        $cases = [
            ['png', $png, true],
            ['jpg', $this->imageBytes('jpeg', 30, 40), true],
            ['webp', $this->imageBytes('webp', 700, 20), true],
            ['png', 'plain text pretending to be a png', false],
            ['png', substr($png, 0, 30), false],
            ['png', $gif, false],
            ['jpg', $gif, false],
            ['png', '<?php echo 1;', false],
            // Allowed type, but over 2 MB: a valid PNG header followed by padding.
            ['png', $png.str_repeat('A', 2 * 1024 * 1024), false],
        ];
        mt_srand(20261211);
        shuffle($cases);

        foreach ($cases as [$ext, $bytes, $accepted]) {
            $before = $contact->refresh()->photo_path;
            $response = $this->actingAs($manager)->post("/api/v1/contacts/{$contact->id}/photo", [
                'photo' => UploadedFile::fake()->createWithContent("upload.$ext", $bytes),
            ], ['Accept' => 'application/json']);

            if ($accepted) {
                $response->assertOk();
                $this->assertNotNull($contact->refresh()->photo_path);
            } else {
                $response->assertUnprocessable()->assertJsonValidationErrors('photo');
                $this->assertSame($before, $contact->refresh()->photo_path, 'A rejected upload keeps the old photo');
            }
        }
    }
}
