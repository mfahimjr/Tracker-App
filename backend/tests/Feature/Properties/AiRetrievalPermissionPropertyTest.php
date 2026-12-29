<?php

namespace Tests\Feature\Properties;

use App\Enums\AccessLevel;
use App\Models\FolderGrant;
use App\Support\Ai\Retriever;
use App\Support\DirectoryAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\MakesAiDocuments;
use Tests\Concerns\MakesDirectories;
use Tests\TestCase;

class AiRetrievalPermissionPropertyTest extends TestCase
{
    use CreatesUsers, MakesAiDocuments, MakesDirectories, RefreshDatabase;

    /**
     * Feature: tracker-2-phase4-ai, Property 1: Retrieval returns only permitted chunks
     *
     * For any folder tree, grants and user, every returned passage is from a live Document, in its current
     * Version, in a Folder the user may view, and not in a Managers-only tree. A grant change shows on the next
     * query with no re-indexing.
     *
     * Validates: Requirements 3.1, 3.2, 3.4
     */
    public function test_returned_passages_are_always_permitted(): void
    {
        Storage::fake('local');
        mt_srand(20261231);
        $staff = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $access = app(DirectoryAccess::class);

        $folders = [];
        for ($i = 0; $i < 14; $i++) {
            $parent = $i > 2 && mt_rand(0, 2) > 0 ? $folders[mt_rand(0, $i - 1)] : null;
            $folders[] = $this->folder('F'.$i, $parent, $i === 1);
        }
        $documents = [];
        foreach ($folders as $i => $folder) {
            for ($d = 0, $n = mt_rand(1, 3); $d < $n; $d++) {
                $documents[] = $this->storedDocument($folder, "doc-$i-$d.txt", "Shared keyword orchid appears in folder $i file $d.");
            }
        }

        for ($round = 0; $round < 12; $round++) {
            FolderGrant::query()->delete();
            foreach ($folders as $folder) {
                if (mt_rand(0, 3) === 0) {
                    $this->grant($folder, mt_rand(0, 1) ? 'Staff' : $staff, AccessLevel::View);
                }
            }
            if (mt_rand(0, 2) === 0) {
                $documents[mt_rand(0, count($documents) - 1)]->delete();
            }
            $access->refresh();

            foreach ([$staff, $other, $admin] as $user) {
                $passages = app(Retriever::class)->search($user, 'orchid keyword');

                $this->assertLessThanOrEqual(8, count($passages));
                foreach ($passages as $p) {
                    $document = $p['document'];
                    $this->assertNull($document->deleted_at);
                    $this->assertNotNull($access->level($user, $document->folder_id), "user {$user->id} got a hidden folder");
                    $this->assertFalse($access->isRestricted($document->folder_id), 'a Managers-only folder was searched');
                }
            }
        }
    }
}
