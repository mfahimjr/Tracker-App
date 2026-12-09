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

class LeaveMedicalAttachmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2030-03-04 02:00:00');
        CarbonImmutable::setTestNow('2030-03-04 02:00:00');
        $this->seed(RoleSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function staff(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('Staff');

        return $user;
    }

    public function test_medical_leave_without_attachment_is_accepted_and_awaits_document(): void
    {
        $this->actingAs($this->staff())->postJson('/api/v1/leaves', [
            'type' => 'Medical', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'Pending')
            ->assertJsonPath('data.awaiting_document', true);
    }

    public function test_medical_leave_with_attachment_is_stored_privately_and_not_awaiting_document(): void
    {
        Storage::fake('local');

        $response = $this->actingAs($this->staff())->post('/api/v1/leaves', [
            'type' => 'Medical', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05',
            'attachment' => UploadedFile::fake()->create('mc-sample.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.awaiting_document', false)
            ->assertJsonPath('data.attachment_name', 'mc-sample.pdf');

        $leave = LeaveRequest::findOrFail($response->json('data.id'));
        $this->assertMatchesRegularExpression('#^leave-attachments/'.$leave->id.'/[0-9a-f-]{36}\.pdf$#', $leave->attachment_path);
        Storage::disk('local')->assertExists($leave->attachment_path);
    }

    public function test_client_supplied_attachment_name_without_a_file_is_ignored(): void
    {
        $this->actingAs($this->staff())->postJson('/api/v1/leaves', [
            'type' => 'Medical', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05',
            'attachment_name' => 'mc.pdf',
        ])->assertCreated()->assertJsonPath('data.awaiting_document', true);
    }

    public function test_replacing_the_attachment_deletes_the_previous_file(): void
    {
        Storage::fake('local');
        $staff = $this->staff();
        $payload = ['type' => 'Medical', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05'];

        $id = $this->actingAs($staff)->post('/api/v1/leaves', $payload + [
            'attachment' => UploadedFile::fake()->create('first.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $oldPath = LeaveRequest::findOrFail($id)->attachment_path;

        // Multipart bodies are only parsed on POST, so the edit uses method spoofing.
        $this->actingAs($staff)->post("/api/v1/leaves/{$id}", $payload + [
            '_method' => 'PUT',
            'attachment' => UploadedFile::fake()->image('second.png'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.attachment_name', 'second.png');

        $newPath = LeaveRequest::findOrFail($id)->attachment_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);
    }

    public function test_editing_without_a_new_file_keeps_the_attachment(): void
    {
        Storage::fake('local');
        $staff = $this->staff();
        $payload = ['type' => 'Medical', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05'];

        $id = $this->actingAs($staff)->post('/api/v1/leaves', $payload + [
            'attachment' => UploadedFile::fake()->create('mc.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $path = LeaveRequest::findOrFail($id)->attachment_path;

        $this->actingAs($staff)->putJson("/api/v1/leaves/{$id}", $payload + ['reason' => 'Updated'])
            ->assertOk()->assertJsonPath('data.attachment_name', 'mc.pdf');

        $this->assertSame($path, LeaveRequest::findOrFail($id)->attachment_path);
        Storage::disk('local')->assertExists($path);
    }

    /**
     * @return array<string, array{0: \Closure(): UploadedFile}>
     */
    public static function rejectedFiles(): array
    {
        return [
            'oversized pdf' => [fn () => UploadedFile::fake()->create('big.pdf', 5121, 'application/pdf')],
            'wrong type' => [fn () => UploadedFile::fake()->create('notes.txt', 10, 'text/plain')],
            'pdf content with a txt extension' => [fn () => UploadedFile::fake()->createWithContent('mc.txt', "%PDF-1.4\n%fake\n")],
        ];
    }

    #[DataProvider('rejectedFiles')]
    public function test_invalid_attachment_is_rejected_before_storage(\Closure $makeFile): void
    {
        Storage::fake('local');

        $this->actingAs($this->staff())->post('/api/v1/leaves', [
            'type' => 'Medical', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05',
            'attachment' => $makeFile(),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('attachment');

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, LeaveRequest::count());
    }
}
