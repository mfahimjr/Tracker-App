<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFolderRequest;
use App\Http\Requests\UpdateFolderRequest;
use App\Http\Resources\FolderResource;
use App\Models\Document;
use App\Models\Folder;
use App\Support\DirectoryAccess;
use App\Support\DirectoryTrash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * tracker-2-phase4-directories, requirements 1 and 2. Access is decided by DirectoryPolicy through DirectoryAccess.
 */
class FolderController extends Controller
{
    /** Folders the user may view, with counts of what they may see (requirement 1.3). */
    public function tree(Request $request, DirectoryAccess $access): AnonymousResourceCollection
    {
        $visible = $access->visibleFolderIds($request->user());
        $folders = Folder::query()->whereIn('id', $visible)->orderBy('name_key')->get();

        $documents = Document::query()->whereIn('folder_id', $visible)
            ->selectRaw('folder_id, count(*) as total')->groupBy('folder_id')->pluck('total', 'folder_id');
        $children = $folders->groupBy('parent_id');

        $total = function (int $id) use (&$total, $documents, $children): int {
            return (int) ($documents[$id] ?? 0) + $children->get($id, collect())->sum(fn (Folder $c) => $total($c->id));
        };

        foreach ($folders as $folder) {
            $folder->setAttribute('folder_count', $children->get($folder->id, collect())->count());
            $folder->setAttribute('document_count', (int) ($documents[$folder->id] ?? 0));
            $folder->setAttribute('total_document_count', $total($folder->id));
        }

        return FolderResource::collection($folders)->additional(['meta' => ['can_create_root' => $access->isManager($request->user())]]);
    }

    public function store(StoreFolderRequest $request, DirectoryAccess $access): JsonResponse
    {
        $folder = Folder::create([
            'parent_id' => $request->integer('parent_id') ?: null,
            'name' => $request->validated('name'),
            'created_by' => $request->user()->id,
        ]);
        $access->refresh();
        activity('directories')->causedBy($request->user())->performedOn($folder)
            ->withProperties(['name' => $folder->name, 'parent_id' => $folder->parent_id])->event('created')->log('folder created');

        return (new FolderResource($folder))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateFolderRequest $request, Folder $folder, DirectoryAccess $access): FolderResource
    {
        $before = ['name' => $folder->name, 'parent_id' => $folder->parent_id];
        if ($request->has('name')) {
            $folder->name = $request->validated('name');
        }
        if ($request->has('parent_id')) {
            $folder->parent_id = $request->integer('parent_id') ?: null;
        }
        if ($folder->isDirty()) {
            $folder->save();
            $access->refresh();
            $moved = $before['parent_id'] !== $folder->parent_id;
            activity('directories')->causedBy($request->user())->performedOn($folder)
                ->withProperties(['from' => $before, 'to' => ['name' => $folder->name, 'parent_id' => $folder->parent_id]])
                ->event($moved ? 'moved' : 'renamed')->log($moved ? 'folder moved' : 'folder renamed');
        }

        return new FolderResource($folder);
    }

    /** Moves the folder and everything in it to the Trash and reports how much that was (requirement 2.4). */
    public function destroy(Folder $folder, DirectoryTrash $trash, Request $request): JsonResponse
    {
        $this->authorize('manage', $folder);

        return response()->json(['data' => $trash->trashFolder($folder, $request->user())]);
    }
}
