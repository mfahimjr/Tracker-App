<?php

namespace Tests\Feature;

use App\Models\DocumentChunk;
use App\Models\DocumentVersion;
use App\Support\Ai\Chunker;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\MakesAiDocuments;
use Tests\Concerns\MakesDirectories;
use Tests\Concerns\MakesImages;
use Tests\TestCase;

// tracker-2-phase4-ai, requirement 2.
class AiIndexingTest extends TestCase
{
    use CreatesUsers, MakesAiDocuments, MakesDirectories, MakesImages, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_an_upload_is_indexed_without_failing_the_upload(): void
    {
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();

        $this->uploadTo($admin, $folder, [$this->textFile('policy.txt', "Remote work policy.\n\nStaff may work from home on Fridays.")])
            ->assertOk()->assertJsonPath('results.0.ok', true);

        $version = DocumentVersion::firstOrFail();
        $this->assertSame('indexed', $version->index_status);
        $this->assertSame(1, DocumentChunk::where('version_id', $version->id)->count());
        $this->assertStringContainsString('work from home on Fridays', (string) $version->document->text_content);
    }

    public function test_images_are_skipped_and_docx_text_is_read(): void
    {
        $admin = $this->userWithRole('Admin');
        $folder = $this->folder();
        $docx = UploadedFile::fake()->createWithContent('plan.docx', $this->docxBytes(['Quarterly plan', 'Hire two engineers in March.']));

        $this->uploadTo($admin, $folder, [UploadedFile::fake()->createWithContent('logo.png', $this->imageBytes('png')), $docx])->assertOk();

        $this->assertSame('skipped', DocumentVersion::where('mime', 'image/png')->value('index_status'));
        $word = DocumentVersion::where('mime', 'like', '%wordprocessingml%')->firstOrFail();
        $this->assertSame('indexed', $word->index_status);
        $this->assertStringContainsString('Hire two engineers in March.', DocumentChunk::where('version_id', $word->id)->value('text'));
    }

    public function test_entity_expansion_is_refused_and_marked_failed(): void
    {
        $folder = $this->folder();
        $bomb = '<?xml version="1.0"?><!DOCTYPE lolz [<!ENTITY lol "lol"><!ENTITY lol2 "&lol;&lol;&lol;&lol;">]>'
            .'<w:document xmlns:w="x"><w:body><w:p><w:r><w:t>&lol2;</w:t></w:r></w:p></w:body></w:document>';

        $document = $this->storedDocument($folder, 'bomb.docx', $this->docxBytes([], $bomb), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $version = $document->currentVersion;
        $this->assertSame('failed', $version->index_status);
        $this->assertStringContainsString('DTD', (string) $version->index_note);
        $this->assertSame(0, DocumentChunk::count());
    }

    public function test_a_pdf_without_a_text_layer_fails_with_a_reason(): void
    {
        $document = $this->storedDocument($this->folder(), 'scan.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n", 'application/pdf');

        $this->assertSame('failed', $document->currentVersion->index_status);
        $this->assertNotEmpty($document->currentVersion->index_note);
    }

    public function test_a_new_version_replaces_the_searchable_text_and_pruned_versions_lose_their_chunks(): void
    {
        config(['directories.versions_keep' => 1]);
        $folder = $this->folder();
        $document = $this->storedDocument($folder, 'notes.txt', 'Old wording about budgets.');
        $first = $document->current_version_id;

        $this->addVersion($document, 'New wording about hiring.');
        app(DocumentStore::class)->prune($document->id);

        $this->assertSame(0, DocumentChunk::where('version_id', $first)->count());
        $this->assertStringContainsString('hiring', (string) $document->refresh()->text_content);
    }

    public function test_reindex_command_queues_current_versions(): void
    {
        $document = $this->storedDocument($this->folder(), 'a.txt', 'Alpha beta gamma.');
        DocumentChunk::query()->delete();

        $this->artisan('ai:reindex')->expectsOutputToContain('Queued 1 document(s)')->assertSuccessful();

        $this->assertSame(1, DocumentChunk::where('version_id', $document->current_version_id)->count());
    }

    /**
     * Feature: tracker-2-phase4-ai, Property 7: Chunker covers the text
     *
     * For any text, the cores joined are the whole text, and every core but the last has min to max words.
     *
     * Validates: Requirements 2.2
     */
    public function test_chunk_cores_cover_the_text_within_bounds(): void
    {
        mt_srand(20261229);
        $chunker = new Chunker;
        ['min_words' => $min, 'max_words' => $max] = config('ai.chunk');

        for ($run = 0; $run < 40; $run++) {
            $paragraphs = [];
            for ($p = 0, $count = mt_rand(1, 12); $p < $count; $p++) {
                $paragraphs[] = implode(' ', array_map(fn () => 'w'.mt_rand(1, 999), range(1, mt_rand(1, 350))));
            }
            $text = implode("\n\n", $paragraphs);

            $chunks = $chunker->split($text);

            $this->assertSame(preg_split('/\s+/', trim($text)), preg_split('/\s+/', implode(' ', array_column($chunks, 'core'))));
            foreach ($chunks as $i => $chunk) {
                $words = count(preg_split('/\s+/', $chunk['core']));
                $this->assertLessThanOrEqual($max, $words);
                if ($i < count($chunks) - 1) {
                    $this->assertGreaterThanOrEqual($min, $words);
                }
                $this->assertStringEndsWith($chunk['core'], $chunk['text']);
            }
        }
    }
}
