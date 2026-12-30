<?php

namespace App\Support;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Soft delete, restore and permanent removal (tracker-2-phase4-directories, requirements 2.4 and 10).
 * A folder and everything live inside it get the same `deleted_at`, which is how a restore finds the
 * items that went with it and leaves earlier deletions in the Trash.
 */
class DirectoryTrash
{
    public function __construct(private readonly DocumentStore $store, private readonly DirectoryAccess $access) {}

    /**
     * @return array{folders: int, documents: int}
     */
    public function trashFolder(Folder $folder, User $user, ?Carbon $at = null): array
    {
        $at ??= now();
        $this->access->refresh();
        $ids = $this->access->subtreeIds($folder);

        return DB::transaction(function () use ($folder, $user, $ids, $at) {
            $documents = Document::whereIn('folder_id', $ids)->update(['deleted_at' => $at, 'deleted_by' => $user->id]);
            $folders = Folder::whereIn('id', $ids)->update(['deleted_at' => $at, 'deleted_by' => $user->id]);
            activity('directories')->causedBy($user)->performedOn($folder)
                ->withProperties(['folders' => $folders, 'documents' => $documents])->event('deleted')->log('folder moved to trash');
            $this->access->refresh();

            return ['folders' => $folders, 'documents' => $documents];
        });
    }

    public function trashDocument(Document $document, User $user): void
    {
        $document->forceFill(['deleted_by' => $user->id])->save();
        $document->delete();
        activity('directories')->causedBy($user)->performedOn($document)->event('deleted')->log('file moved to trash');
    }

    /**
     * @return bool true when the parent was also deleted, so the folder went to the root (requirement 10.3)
     *
     * @throws UploadRejected 409 when a live sibling has the name
     */
    public function restoreFolder(Folder $folder, User $user): bool
    {
        $parentGone = $folder->parent_id !== null && ! Folder::whereKey($folder->parent_id)->exists();
        $parentId = $parentGone ? null : $folder->parent_id;
        $taken = Folder::query()->where('parent_id', $parentId)->where('name_key', $folder->name_key)->whereKeyNot($folder->id)->exists();
        if ($taken) {
            throw new UploadRejected('A folder with this name already exists there. Rename it first.', 409);
        }

        DB::transaction(function () use ($folder, $parentId, $user) {
            $stamp = $folder->deleted_at;
            $ids = [$folder->id];
            for ($i = 0; $i < count($ids); $i++) {
                array_push($ids, ...Folder::onlyTrashed()->where('parent_id', $ids[$i])->where('deleted_at', $stamp)->pluck('id')->all());
            }
            Document::onlyTrashed()->whereIn('folder_id', $ids)->where('deleted_at', $stamp)->update(['deleted_at' => null, 'deleted_by' => null]);
            Folder::onlyTrashed()->whereIn('id', $ids)->update(['deleted_at' => null, 'deleted_by' => null]);
            if ($parentId !== $folder->parent_id) {
                Folder::whereKey($folder->id)->update(['parent_id' => $parentId]);
            }
            activity('directories')->causedBy($user)->performedOn($folder)->event('restored')->log('folder restored from trash');
        });
        $this->access->refresh();

        return $parentGone;
    }

    /** @throws UploadRejected 409 when the name is taken, 404 when the folder itself is in the Trash */
    public function restoreDocument(Document $document, User $user): void
    {
        if (! Folder::whereKey($document->folder_id)->exists()) {
            throw new UploadRejected('Restore the folder first.', 409);
        }
        $taken = Document::query()->where('folder_id', $document->folder_id)->where('name_key', $document->name_key)->exists();
        if ($taken) {
            throw new UploadRejected('A file with this name already exists in the folder. Rename one of them first.', 409);
        }
        $document->restore();
        $document->forceFill(['deleted_by' => null])->save();
        activity('directories')->causedBy($user)->performedOn($document)->event('restored')->log('file restored from trash');
    }

    public function purgeDocument(Document $document): void
    {
        foreach (DocumentVersion::where('document_id', $document->id)->get() as $version) {
            $this->store->disk()->delete($version->disk_path);
        }
        $document->forceDelete();
    }

    public function purgeFolder(Folder $folder): void
    {
        $ids = [$folder->id];
        for ($i = 0; $i < count($ids); $i++) {
            array_push($ids, ...Folder::withTrashed()->where('parent_id', $ids[$i])->pluck('id')->all());
        }
        Document::withTrashed()->whereIn('folder_id', $ids)->each(fn (Document $d) => $this->purgeDocument($d));
        foreach (array_reverse($ids) as $id) {
            Folder::withTrashed()->whereKey($id)->forceDelete();
        }
        $this->access->refresh();
    }

    /**
     * Permanently removes whatever was trashed more than the retention period ago (requirement 10.4).
     *
     * @return array{folders: int, documents: int}
     */
    public function purgeExpired(?Carbon $now = null): array
    {
        $cutoff = ($now ?? now())->copy()->subDays((int) config('directories.trash_days'));
        $documents = 0;
        $folders = 0;
        Folder::onlyTrashed()->where('deleted_at', '<', $cutoff)->orderBy('id')->get()->each(function (Folder $f) use (&$folders) {
            // An earlier iteration may have removed it as part of a parent.
            if (Folder::withTrashed()->whereKey($f->id)->exists()) {
                $this->purgeFolder($f);
                $folders++;
            }
        });
        Document::onlyTrashed()->where('deleted_at', '<', $cutoff)->each(function (Document $d) use (&$documents) {
            $this->purgeDocument($d);
            $documents++;
        });

        return ['folders' => $folders, 'documents' => $documents];
    }
}
