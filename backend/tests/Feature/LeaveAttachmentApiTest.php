<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /api/v1/leaves/{leave}/attachment (spec 11.3, 11.6, 11.7) and upload validation (spec 11.2).
 */
class LeaveAttachmentApiTest extends TestCase
{
    use RefreshDatabase;

    private const PAYLOAD = ['type' => 'Medical', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2030-03-04 02:00:00');
        CarbonImmutable::setTestNow('2030-03-04 02:00:00');
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function submitWithAttachment(User $applicant, string $filename = 'My MC (Dr Tan).pdf'): LeaveRequest
    {
        $id = $this->actingAs($applicant)->post('/api/v1/leaves', self::PAYLOAD + [
            'attachment' => UploadedFile::fake()->createWithContent($filename, "%PDF-1.4\n%test document\n"),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        return LeaveRequest::findOrFail($id);
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function authorisedViewers(): array
    {
        return [
            'applicant' => [null],
            'CEO' => ['CEO'],
            'Admin' => ['Admin'],
        ];
    }

    #[DataProvider('authorisedViewers')]
    public function test_authorised_viewer_downloads_the_attachment_with_a_sanitised_filename(?string $viewerRole): void
    {
        $applicant = $this->userWithRole('Staff');
        $leave = $this->submitWithAttachment($applicant);
        $viewer = $viewerRole === null ? $applicant : $this->userWithRole($viewerRole);

        $response = $this->actingAs($viewer)->get("/api/v1/leaves/{$leave->id}/attachment");

        $response->assertOk()->assertDownload('my-mc-dr-tan.pdf');
        $this->assertSame("%PDF-1.4\n%test document\n", $response->streamedContent());
    }

    public function test_download_name_never_carries_path_or_header_characters(): void
    {
        $applicant = $this->userWithRole('Staff');
        $leave = $this->submitWithAttachment($applicant);
        // A stored name with traversal and header-breaking characters, as a hostile client might send.
        $leave->update(['attachment_name' => "../../etc/\"evil\r\nX-Injected: 1\".pdf"]);

        $disposition = $this->actingAs($applicant)->get("/api/v1/leaves/{$leave->id}/attachment")
            ->assertOk()
            ->headers->get('Content-Disposition');

        $this->assertStringStartsWith('attachment;', $disposition);
        $this->assertStringNotContainsString('..', $disposition);
        $this->assertStringNotContainsString('/', $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
        $this->assertStringNotContainsString('X-Injected:', $disposition);
    }

    public function test_leave_without_attachment_returns_404(): void
    {
        $applicant = $this->userWithRole('Staff');
        $id = $this->actingAs($applicant)->postJson('/api/v1/leaves', self::PAYLOAD)->assertCreated()->json('data.id');

        $this->actingAs($applicant)->getJson("/api/v1/leaves/{$id}/attachment")->assertNotFound();
        $this->actingAs($this->userWithRole('CEO'))->getJson("/api/v1/leaves/{$id}/attachment")->assertNotFound();
    }

    public function test_attachment_missing_from_storage_returns_404(): void
    {
        $applicant = $this->userWithRole('Staff');
        $leave = $this->submitWithAttachment($applicant);
        Storage::disk('local')->delete($leave->attachment_path);

        $this->actingAs($applicant)->getJson("/api/v1/leaves/{$leave->id}/attachment")->assertNotFound();
    }

    public function test_staff_who_is_not_the_applicant_is_forbidden(): void
    {
        $leave = $this->submitWithAttachment($this->userWithRole('Staff'));

        $this->actingAs($this->userWithRole('Staff'))
            ->getJson("/api/v1/leaves/{$leave->id}/attachment")
            ->assertForbidden();
    }

    public function test_staff_who_is_not_the_applicant_is_forbidden_even_without_an_attachment(): void
    {
        // 403 before 404, so a non-viewer cannot probe which requests carry a document.
        $id = $this->actingAs($this->userWithRole('Staff'))->postJson('/api/v1/leaves', self::PAYLOAD)
            ->assertCreated()->json('data.id');

        $this->actingAs($this->userWithRole('Staff'))
            ->getJson("/api/v1/leaves/{$id}/attachment")
            ->assertForbidden();
    }

    public function test_unauthenticated_request_returns_401(): void
    {
        $leave = $this->submitWithAttachment($this->userWithRole('Staff'));
        $this->app['auth']->forgetGuards();

        $this->getJson("/api/v1/leaves/{$leave->id}/attachment")->assertUnauthorized();
    }

    /**
     * @return array<string, array{0: \Closure(): UploadedFile}>
     */
    public static function rejectedUploads(): array
    {
        return [
            'png over 5 MB' => [fn () => UploadedFile::fake()->image('scan.png')->size(5121)],
            'gif image' => [fn () => UploadedFile::fake()->image('scan.gif')],
        ];
    }

    #[DataProvider('rejectedUploads')]
    public function test_invalid_upload_is_rejected_with_422(\Closure $makeFile): void
    {
        $this->actingAs($this->userWithRole('Staff'))->post('/api/v1/leaves', self::PAYLOAD + [
            'attachment' => $makeFile(),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('attachment');

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, LeaveRequest::count());
    }
}
