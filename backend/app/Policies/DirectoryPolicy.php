<?php

namespace App\Policies;

use App\Enums\AccessLevel;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use App\Support\DirectoryAccess;
use Illuminate\Auth\Access\Response;

/**
 * tracker-2-phase4-directories, requirement 5. Registered for Folder and Document. A folder the user cannot
 * view answers 404, so its existence is not leaked (5.6). One that is visible but not permitted answers 403.
 */
class DirectoryPolicy
{
    public function __construct(private readonly DirectoryAccess $access) {}

    public function view(User $user, Folder|Document $item): Response
    {
        return $this->require($user, $item, AccessLevel::View);
    }

    /** Edit: create folders and upload inside, edit and delete files. */
    public function edit(User $user, Folder|Document $item): Response
    {
        return $this->require($user, $item, AccessLevel::Edit);
    }

    /** Manage: rename, move and delete folders, restore versions, change grants. */
    public function manage(User $user, Folder|Document $item): Response
    {
        return $this->require($user, $item, AccessLevel::Manage);
    }

    /** Folders at the top of the tree belong to Managers. */
    public function createRoot(User $user): bool
    {
        return $this->access->isManager($user);
    }

    public function trash(User $user): bool
    {
        return $this->access->isManager($user);
    }

    private function require(User $user, Folder|Document $item, AccessLevel $needed): Response
    {
        $folderId = $item instanceof Document ? $item->folder_id : $item->id;
        $level = $this->access->level($user, $folderId);
        if ($level === null) {
            return Response::denyAsNotFound('Not Found');
        }

        return $level->atLeast($needed) ? Response::allow() : Response::deny('You do not have permission to do this.');
    }
}
