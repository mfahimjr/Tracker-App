<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Folder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Creates a Document with one stored Version (a small text file) on the configured disk.
 * Tests call Storage::fake() first, so nothing reaches the real disk.
 *
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    public function definition(): array
    {
        return ['folder_id' => Folder::factory(), 'name' => fake()->unique()->word().'.txt'];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Document $document) {
            $content = 'Content of '.$document->name;
            $path = 'directories/test/'.Str::ulid();
            Storage::disk(config('directories.disk'))->put($path, $content);
            $version = DocumentVersion::create([
                'document_id' => $document->id,
                'number' => 1,
                'disk_path' => $path,
                'size' => strlen($content),
                'mime' => 'text/plain',
                'sha256' => hash('sha256', $content),
                'uploaded_by' => $document->created_by,
            ]);
            $document->forceFill(['current_version_id' => $version->id])->save();
        });
    }
}
