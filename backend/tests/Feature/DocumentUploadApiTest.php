<?php

namespace Tests\Feature;

use App\Enums\AccessLevel;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Support\FileScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\MakesDirectories;
use Tests\Concerns\MakesImages;
use Tests\TestCase;

// tracker-2-phase4-directories, requirements 3, 4, 13.2 and 13.3.
class DocumentUploadApiTest extends TestCase
{
    use CreatesUsers, MakesDirectories, MakesImages, RefreshDatabase;

    public function test_requires_authentication(): void
    {
        $folder = $this->folder();

        $this->postJson("/api/v1/folders/{$folder->id}/documents", [])->assertUnauthorized();
    }

    public function test_admin_uploads_several_files_and_each_gets_a_result_with_hash_and_size(): void
    {
        Storage::fake('local');
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $response = $this->uploadTo($admin, $folder, [$this->textFile('a.txt', 'alpha'), $this->pdfFile('b.pdf')], ['descriptions' => ['First', 'Second']])->assertOk();

        $response->assertJsonPath('results.0.ok', true)->assertJsonPath('results.1.ok', true)
            ->assertJsonPath('results.0.document.description', 'First')->assertJsonPath('results.0.document.mime', 'text/plain')
            ->assertJsonPath('results.0.document.version', 1)->assertJsonPath('results.1.document.mime', 'application/pdf');
        $version = DocumentVersion::whereHas('document', fn ($q) => $q->where('name', 'a.txt'))->firstOrFail();
        $this->assertSame(hash('sha256', 'alpha'), $version->sha256);
        $this->assertSame(5, $version->size);
        Storage::disk('local')->assertExists($version->disk_path);
        $this->assertMatchesRegularExpression('#^directories/\d{4}/\d{2}/[0-9A-Z]{26}$#', $version->disk_path);
        $this->assertStringNotContainsString('disk_path', $response->getContent());
    }

    public function test_staff_with_view_only_gets_403_and_staff_without_access_gets_404(): void
    {
        Storage::fake('local');
        $staff = $this->userWithRole('Staff');
        $visible = $this->folder('Visible');
        $hidden = $this->folder('Hidden');
        $this->grant($visible, 'Staff', AccessLevel::View);

        $this->uploadTo($staff, $visible, [$this->textFile()])->assertForbidden();
        $this->uploadTo($staff, $hidden, [$this->textFile()])->assertNotFound();
        $this->assertSame(0, Document::count());
    }

    public function test_staff_with_edit_uploads_into_the_folder_and_sub_folders(): void
    {
        Storage::fake('local');
        $staff = $this->userWithRole('Staff');
        $parent = $this->folder('Parent');
        $child = $this->folder('Child', $parent);
        $this->grant($parent, $staff, AccessLevel::Edit);

        $this->uploadTo($staff, $child, [$this->textFile()])->assertOk()->assertJsonPath('results.0.ok', true);
    }

    public function test_one_failing_file_does_not_stop_the_batch(): void
    {
        Storage::fake('local');
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $response = $this->uploadTo($admin, $folder, [$this->textFile('bad.exe', 'MZ'), $this->textFile('good.txt', 'ok')])->assertOk();

        $response->assertJsonPath('results.0.ok', false)->assertJsonPath('results.0.error', 'This file type is not allowed.')
            ->assertJsonPath('results.1.ok', true);
        $this->assertSame(['good.txt'], Document::pluck('name')->all());
    }

    public function test_files_beyond_the_batch_limit_are_rejected_individually(): void
    {
        Storage::fake('local');
        config(['directories.max_batch' => 2]);
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $response = $this->uploadTo($admin, $folder, [$this->textFile('1.txt'), $this->textFile('2.txt'), $this->textFile('3.txt')])->assertOk();

        $response->assertJsonPath('results.1.ok', true)->assertJsonPath('results.2.ok', false)
            ->assertJsonPath('results.2.error', 'At most 2 files can be uploaded at once.');
        $this->assertSame(2, Document::count());
    }

    public function test_request_without_files_returns_422(): void
    {
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $this->actingAs($admin)->postJson("/api/v1/folders/{$folder->id}/documents", [])->assertUnprocessable()->assertJsonValidationErrors('files');
    }

    public function test_description_over_500_characters_returns_422(): void
    {
        Storage::fake('local');
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $this->uploadTo($admin, $folder, [$this->textFile()], ['descriptions' => [str_repeat('x', 501)]])->assertUnprocessable()->assertJsonValidationErrors('descriptions.0');
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function hostileFiles(): array
    {
        return [
            'html renamed pdf' => ['report.pdf', '<html><script>alert(1)</script></html>', 'The content does not match the file type.'],
            'php renamed png' => ['pic.png', '<?php echo 1;', 'The content does not match the file type.'],
            'script renamed txt' => ['a.txt', '<!DOCTYPE html><html><body><script>1</script></body></html>', 'The content does not match the file type.'],
            'exe' => ['setup.exe', 'MZ', 'This file type is not allowed.'],
            'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>', 'This file type is not allowed.'],
            'html' => ['page.html', '<html></html>', 'This file type is not allowed.'],
            'double extension php last' => ['evil.pdf.php', '%PDF-1.4', 'This file type is not allowed.'],
            'no extension' => ['README', 'plain', 'This file type is not allowed.'],
            'zero bytes' => ['empty.txt', '', 'The file is empty.'],
            'docx that is not a zip' => ['letter.docx', 'not a zip at all', 'The content does not match the file type.'],
            'plain zip named docx' => ['letter.docx', "PK\x05\x06".str_repeat("\0", 18), 'The content does not match the file type.'],
        ];
    }

    #[DataProvider('hostileFiles')]
    public function test_rejects_hostile_file_with_a_per_file_error_and_stores_nothing(string $name, string $content, string $error): void
    {
        Storage::fake('local');
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $this->uploadTo($admin, $folder, [UploadedFile::fake()->createWithContent($name, $content)])
            ->assertOk()->assertJsonPath('results.0.ok', false)->assertJsonPath('results.0.error', $error);

        $this->assertSame(0, Document::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function traversalNames(): array
    {
        return [
            'unix traversal' => ['../../../etc/passwd.txt', 'passwd.txt'],
            'windows traversal' => ['..\\..\\windows\\win.txt', 'win.txt'],
            'absolute path' => ['/var/www/shell.txt', 'shell.txt'],
            'control characters' => ["bad\x00name\x1f.txt", 'badname.txt'],
            'right to left override' => ["gnp.\u{202E}txt", 'gnp.txt'],
        ];
    }

    #[DataProvider('traversalNames')]
    public function test_path_traversal_in_the_file_name_is_reduced_to_a_plain_name_and_never_used_as_a_path(string $given, string $expected): void
    {
        Storage::fake('local');
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $this->uploadTo($admin, $folder, [UploadedFile::fake()->createWithContent($given, 'content')])
            ->assertOk()->assertJsonPath('results.0.ok', true)->assertJsonPath('results.0.document.name', $expected);

        $path = DocumentVersion::firstOrFail()->disk_path;
        $this->assertStringNotContainsString($expected, $path);
        $this->assertStringStartsWith('directories/', $path);
    }

    public function test_file_over_the_size_limit_is_rejected(): void
    {
        Storage::fake('local');
        config(['directories.max_size_kb' => 1]);
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $this->uploadTo($admin, $folder, [$this->textFile('big.txt', str_repeat('a', 1025))])
            ->assertOk()->assertJsonPath('results.0.ok', false)->assertJsonPath('results.0.error', 'The file is larger than 0 MB.');
        $this->uploadTo($admin, $folder, [$this->textFile('edge.txt', str_repeat('a', 1024))])->assertJsonPath('results.0.ok', true);
    }

    public function test_real_image_and_text_types_are_accepted(): void
    {
        Storage::fake('local');
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $files = [$this->imageUpload('png', 10, 10, 'a'), $this->imageUpload('jpeg', 10, 10, 'b'), $this->textFile('c.md', "# Title\n\nBody"), $this->textFile('d.csv', "a,b\n1,2\n")];
        $response = $this->uploadTo($admin, $folder, $files)->assertOk();

        foreach ([0, 1, 2, 3] as $i) {
            $response->assertJsonPath("results.{$i}.ok", true);
        }
        $response->assertJsonPath('results.2.document.mime', 'text/markdown')->assertJsonPath('results.3.document.mime', 'text/csv');
    }

    public function test_same_name_returns_409_for_that_file_unless_replace_is_true(): void
    {
        Storage::fake('local');
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();
        $this->uploadTo($admin, $folder, [$this->textFile('Plan.txt', 'v1')])->assertOk();

        $this->uploadTo($admin, $folder, [$this->textFile('plan.TXT', 'v2')])
            ->assertOk()->assertJsonPath('results.0.ok', false)->assertJsonPath('results.0.status', 409);
        $this->assertSame(1, DocumentVersion::count());

        $this->uploadTo($admin, $folder, [$this->textFile('plan.TXT', 'v2')], ['replace' => true])
            ->assertOk()->assertJsonPath('results.0.ok', true)->assertJsonPath('results.0.document.version', 2);
        $this->assertSame(1, Document::count());
        $this->assertSame([1, 2], DocumentVersion::orderBy('number')->pluck('number')->all());
    }

    public function test_threat_found_by_the_scanner_rejects_the_file_and_records_activity(): void
    {
        Storage::fake('local');
        config(['directories.scanner' => ThreatScanner::class]);
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $this->uploadTo($admin, $folder, [$this->textFile('x.txt', 'EICAR')])
            ->assertOk()->assertJsonPath('results.0.ok', false)->assertJsonPath('results.0.error', 'The file was rejected by the security scan.');

        $this->assertSame(0, Document::count());
        $this->assertDatabaseHas('activity_log', ['log_name' => 'directories', 'event' => 'threat', 'causer_id' => $admin->id]);
    }

    public function test_upload_requests_are_limited_to_60_per_minute(): void
    {
        Storage::fake('local');
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        for ($i = 0; $i < 60; $i++) {
            $this->uploadTo($admin, $folder, [$this->textFile("f{$i}.txt", "c{$i}")])->assertOk();
        }
        $this->uploadTo($admin, $folder, [$this->textFile('last.txt')])->assertTooManyRequests();
    }
}

class ThreatScanner implements FileScanner
{
    public function scan(string $path, string $name): ?string
    {
        return 'Test.Threat';
    }
}
