<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ChecksFolderNames;
use App\Models\Folder;
use App\Support\DirectoryAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Rename and move (tracker-2-phase4-directories, requirements 2.2 and 2.3). Both need Manage on the folder.
 * A move also needs Manage on the target, and may not go into the folder itself or a descendant.
 */
class UpdateFolderRequest extends FormRequest
{
    use ChecksFolderNames;

    public function authorize(): bool
    {
        /** @var Folder $folder */
        $folder = $this->route('folder');
        Gate::authorize('manage', $folder);

        if ($this->has('parent_id')) {
            $target = $this->input('parent_id');
            if ($target === null || $target === '') {
                Gate::authorize('createRoot', Folder::class);
            } elseif (is_numeric($target)) {
                Gate::authorize('manage', Folder::findOrFail((int) $target));
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string'],
            'parent_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            /** @var Folder $folder */
            $folder = $this->route('folder');
            $access = app(DirectoryAccess::class);
            $parentId = $this->has('parent_id') ? ($this->integer('parent_id') ?: null) : $folder->parent_id;

            if ($this->has('parent_id') && $parentId !== null && in_array($parentId, $access->subtreeIds($folder), true)) {
                $validator->errors()->add('parent_id', 'A folder cannot be moved into itself or one of its sub-folders.');

                return;
            }
            if ($this->has('parent_id') && $parentId !== $folder->parent_id) {
                $this->checkDepth($validator, $parentId, $access->height($folder));
            }
            $this->checkFolderName($validator, (string) $this->input('name', $folder->name), $parentId, $folder->id);
        }];
    }
}
