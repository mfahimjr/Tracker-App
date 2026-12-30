<?php

namespace App\Http\Controllers;

use App\Http\Resources\TrashItemResource;
use App\Models\Document;
use App\Models\Folder;
use App\Support\DirectoryTrash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * tracker-2-phase4-directories, requirement 10. Managers only. A folder trashed with its contents is one item:
 * the contents come back with it.
 */
class TrashController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('trash', Folder::class);

        $trashed = Folder::onlyTrashed()->with('deleter:id,name')->get();
        $stamps = $trashed->mapWithKeys(fn (Folder $f) => [$f->id => $f->deleted_at->timestamp]);
        $folders = $trashed->filter(fn (Folder $f) => $f->parent_id === null || ($stamps[$f->parent_id] ?? null) !== $f->deleted_at->timestamp);
        // Documents inside a live folder. Those inside a trashed folder are covered by the folder.
        $documents = Document::onlyTrashed()->whereHas('folder')->with('deleter:id,name')->get();

        $items = $folders->concat($documents)->sortByDesc(fn ($i) => $i->deleted_at->timestamp)->values();

        return response()->json(['data' => TrashItemResource::collection($items)->resolve($request), 'meta' => ['retention_days' => (int) config('directories.trash_days')]]);
    }

    public function restore(Request $request, string $type, int $id, DirectoryTrash $trash): JsonResponse
    {
        $this->authorize('trash', Folder::class);
        abort_unless(in_array($type, ['folder', 'document'], true), 404);

        if ($type === 'folder') {
            $folder = Folder::onlyTrashed()->findOrFail($id);
            $movedToRoot = $trash->restoreFolder($folder, $request->user());

            return response()->json(['data' => ['type' => 'folder', 'id' => $id, 'moved_to_root' => $movedToRoot],
                'message' => $movedToRoot ? 'The original parent folder is deleted, so the folder was restored to the top level.' : 'Folder restored.']);
        }

        $document = Document::onlyTrashed()->findOrFail($id);
        $trash->restoreDocument($document, $request->user());

        return response()->json(['data' => ['type' => 'document', 'id' => $id, 'moved_to_root' => false], 'message' => 'File restored.']);
    }

    public function destroy(Request $request, string $type, int $id, DirectoryTrash $trash): Response
    {
        $this->authorize('trash', Folder::class);
        abort_unless(in_array($type, ['folder', 'document'], true), 404);

        if ($type === 'folder') {
            $folder = Folder::onlyTrashed()->findOrFail($id);
            $trash->purgeFolder($folder);
        } else {
            $document = Document::onlyTrashed()->findOrFail($id);
            $trash->purgeDocument($document);
        }
        activity('directories')->causedBy($request->user())->withProperties(['type' => $type, 'id' => $id])->event('purged')->log('deleted permanently');

        return response()->noContent();
    }
}
