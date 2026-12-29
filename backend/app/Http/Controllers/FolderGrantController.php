<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateFolderGrantRequest;
use App\Http\Resources\FolderGrantResource;
use App\Models\Folder;
use App\Models\FolderGrant;
use App\Support\DirectoryAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * tracker-2-phase4-directories, requirement 5.3 and 5.7. Needs Manage on the folder. Grants of ancestors are listed
 * as read-only with their source folder.
 */
class FolderGrantController extends Controller
{
    public function index(Folder $folder, DirectoryAccess $access): JsonResponse
    {
        $this->authorize('manage', $folder);

        $direct = $folder->grants()->with('user:id,name')->orderBy('id')->get();
        $inherited = collect($access->inheritedGrants($folder))->map(function (array $row) use ($access) {
            $row['grant']->loadMissing('user:id,name');

            return (new FolderGrantResource($row['grant'], ['id' => $row['source_id'], 'name' => $access->folderName($row['source_id'])]))->resolve();
        });

        return response()->json(['data' => [
            'direct' => FolderGrantResource::collection($direct)->resolve(),
            'inherited' => $inherited->values()->all(),
            'managers_only' => $access->isRestricted($folder),
        ]]);
    }

    public function update(UpdateFolderGrantRequest $request, Folder $folder, DirectoryAccess $access): FolderGrantResource
    {
        $subject = $request->filled('role') ? ['role' => $request->validated('role'), 'user_id' => null] : ['role' => null, 'user_id' => (int) $request->validated('user_id')];
        $grant = FolderGrant::updateOrCreate(['folder_id' => $folder->id] + $subject, ['level' => $request->validated('level')]);
        $access->refresh();
        activity('directories')->causedBy($request->user())->performedOn($folder)
            ->withProperties($subject + ['level' => $grant->level->value])->event('grant changed')->log('folder access changed');

        return new FolderGrantResource($grant->load('user:id,name'));
    }

    public function destroy(Request $request, Folder $folder, DirectoryAccess $access): Response
    {
        $this->authorize('manage', $folder);
        $data = $request->validate([
            'role' => ['nullable', 'required_without:user_id', 'in:Admin,Staff'],
            'user_id' => ['nullable', 'required_without:role', 'integer'],
        ]);
        $grant = FolderGrant::where('folder_id', $folder->id)
            ->when(isset($data['role']), fn ($q) => $q->where('role', $data['role']), fn ($q) => $q->where('user_id', $data['user_id']))
            ->firstOrFail();
        $grant->delete();
        $access->refresh();
        activity('directories')->causedBy($request->user())->performedOn($folder)
            ->withProperties(['role' => $grant->role, 'user_id' => $grant->user_id])->event('grant removed')->log('folder access removed');

        return response()->noContent();
    }
}
