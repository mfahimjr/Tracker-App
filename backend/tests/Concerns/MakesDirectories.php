<?php

namespace Tests\Concerns;

use App\Enums\AccessLevel;
use App\Models\Folder;
use App\Models\FolderGrant;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/** Folders, grants and upload files for the Directories tests. Call Storage::fake() in the test first. */
trait MakesDirectories
{
    protected function folder(string $name = 'Docs', ?Folder $parent = null, bool $managersOnly = false): Folder
    {
        return Folder::factory()->state(['name' => $name, 'parent_id' => $parent?->id, 'managers_only' => $managersOnly])->create();
    }

    protected function grant(Folder $folder, User|string $to, AccessLevel $level): FolderGrant
    {
        return FolderGrant::create([
            'folder_id' => $folder->id,
            'role' => is_string($to) ? $to : null,
            'user_id' => $to instanceof User ? $to->id : null,
            'level' => $level,
        ]);
    }

    protected function textFile(string $name = 'notes.txt', string $content = 'hello world'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /** A minimal valid PDF. */
    protected function pdfFile(string $name = 'doc.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  array<string, mixed>  $extra
     */
    protected function uploadTo(User $user, Folder $folder, array $files, array $extra = [])
    {
        return $this->actingAs($user)->post("/api/v1/folders/{$folder->id}/documents", ['files' => $files] + $extra, ['Accept' => 'application/json']);
    }
}
