<?php

namespace Tests\Feature;

use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\MakesImages;
use Tests\TestCase;

// tracker-2-phase2-extras, requirement 7.1 to 7.6.
class ContactPhotoApiTest extends TestCase
{
    use CreatesUsers, MakesImages, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function upload($user, Contact $contact, ?UploadedFile $file = null)
    {
        return $this->actingAs($user)->post("/api/v1/contacts/{$contact->id}/photo", ['photo' => $file ?? $this->imageUpload('png', 800, 600)], ['Accept' => 'application/json']);
    }

    public function test_requires_authentication(): void
    {
        $contact = Contact::factory()->create();

        $this->getJson("/api/v1/contacts/{$contact->id}/photo")->assertUnauthorized();
        $this->postJson("/api/v1/contacts/{$contact->id}/photo")->assertUnauthorized();
        $this->deleteJson("/api/v1/contacts/{$contact->id}/photo")->assertUnauthorized();
    }

    public function test_manager_uploads_a_photo_and_resource_returns_url_but_never_the_path(): void
    {
        $admin = $this->userWithRole('Admin');
        $contact = Contact::factory()->create();

        $res = $this->upload($admin, $contact)->assertOk();

        $this->assertStringStartsWith("/api/v1/contacts/{$contact->id}/photo?v=", $res->json('data.photo_url'));
        $this->assertArrayNotHasKey('photo_path', $res->json('data'));
        Storage::disk('local')->assertExists($contact->refresh()->photo_path);
        $this->assertNull(Contact::factory()->create()->refresh()->photo_path);
        $this->actingAs($admin)->getJson("/api/v1/contacts/{$contact->id}")->assertJsonPath('data.photo_url', $res->json('data.photo_url'));
    }

    public function test_photo_is_streamed_with_nosniff_and_private_cache_to_any_signed_in_user(): void
    {
        $admin = $this->userWithRole('Admin');
        $staff = $this->userWithRole('Staff');
        $contact = Contact::factory()->create();
        $this->upload($admin, $contact)->assertOk();

        $res = $this->actingAs($staff)->get("/api/v1/contacts/{$contact->id}/photo")->assertOk();

        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('private', $res->headers->get('Cache-Control'));
        $this->assertStringStartsWith('image/', $res->headers->get('Content-Type'));
    }

    public function test_show_returns_404_without_a_photo(): void
    {
        $staff = $this->userWithRole('Staff');
        $contact = Contact::factory()->create();

        $this->actingAs($staff)->getJson("/api/v1/contacts/{$contact->id}/photo")->assertNotFound();
    }

    public function test_creator_may_manage_but_other_staff_get_403(): void
    {
        $creator = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');
        $contact = Contact::factory()->create(['created_by' => $creator->id]);

        $this->upload($other, $contact)->assertForbidden();
        $this->actingAs($other)->deleteJson("/api/v1/contacts/{$contact->id}/photo")->assertForbidden();
        $this->upload($creator, $contact)->assertOk();
        $this->actingAs($other)->deleteJson("/api/v1/contacts/{$contact->id}/photo")->assertForbidden();
        $this->assertNotNull($contact->refresh()->photo_path);
        $this->actingAs($creator)->deleteJson("/api/v1/contacts/{$contact->id}/photo")->assertOk()->assertJsonPath('data.photo_url', null);
        $this->assertNull($contact->refresh()->photo_path);
    }

    public function test_replacing_deletes_the_previous_file(): void
    {
        $admin = $this->userWithRole('Admin');
        $contact = Contact::factory()->create();
        $this->upload($admin, $contact)->assertOk();
        $first = $contact->refresh()->photo_path;

        $this->upload($admin, $contact, $this->imageUpload('jpeg'))->assertOk();

        $second = $contact->refresh()->photo_path;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
    }

    public function test_invalid_uploads_return_422_and_keep_the_existing_photo(): void
    {
        $admin = $this->userWithRole('Admin');
        $contact = Contact::factory()->create();
        $this->upload($admin, $contact)->assertOk();
        $kept = $contact->refresh()->photo_path;

        $this->upload($admin, $contact, UploadedFile::fake()->createWithContent('a.png', 'not an image'))->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->upload($admin, $contact, UploadedFile::fake()->create('big.png', 2049))->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->actingAs($admin)->postJson("/api/v1/contacts/{$contact->id}/photo", [])->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->assertSame($kept, $contact->refresh()->photo_path);
        Storage::disk('local')->assertExists($kept);
    }

    public function test_deleting_a_contact_deletes_its_photo_file(): void
    {
        $admin = $this->userWithRole('Admin');
        $contact = Contact::factory()->create();
        $this->upload($admin, $contact)->assertOk();
        $path = $contact->refresh()->photo_path;

        $this->actingAs($admin)->deleteJson("/api/v1/contacts/{$contact->id}")->assertNoContent();

        Storage::disk('local')->assertMissing($path);
    }
}
