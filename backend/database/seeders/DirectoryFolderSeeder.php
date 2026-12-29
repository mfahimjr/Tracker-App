<?php

namespace Database\Seeders;

use App\Enums\AccessLevel;
use App\Models\Folder;
use App\Models\FolderGrant;
use Illuminate\Database\Seeder;

/**
 * tracker-2-phase4-directories, requirements 1.5 and 5.4. The demo tree of the old in-browser data.
 * Idempotent (firstOrCreate), so it is safe on a database that already holds folders. It adds no files:
 * demo files had no content, and a Document needs a stored Version.
 */
class DirectoryFolderSeeder extends Seeder
{
    public function run(): void
    {
        $organisation = $this->folder('Organisation (All Staff)');
        // The default Grant: Staff may view the all-staff folder.
        FolderGrant::firstOrCreate(
            ['folder_id' => $organisation->id, 'role' => 'Staff'],
            ['level' => AccessLevel::View],
        );

        $operations = $this->folder('Operations');
        $this->folder('Templates', $operations);
        $this->folder('Engineering');

        $finance = $this->folder('Finance', null, true);
        $this->folder('Invoices', $finance, true);

        foreach (['Inventory', 'Documentation', 'Artifacts'] as $name) {
            $this->folder($name);
        }
    }

    private function folder(string $name, ?Folder $parent = null, bool $managersOnly = false): Folder
    {
        return Folder::firstOrCreate(
            ['parent_id' => $parent?->id, 'name_key' => mb_strtolower($name)],
            ['name' => $name, 'managers_only' => $managersOnly],
        );
    }
}
