<?php

namespace App\Http\Requests\Concerns;

use App\Models\Folder;
use App\Support\DirectoryAccess;
use App\Support\NameRules;
use Illuminate\Validation\Validator;

/**
 * Name, uniqueness and depth checks shared by folder create and update (requirements 1.2, 1.4, 2.3).
 */
trait ChecksFolderNames
{
    /** Trims the name before validation, so " Docs " and "Docs" count as the same. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => NameRules::clean($this->input('name'))]);
        }
    }

    protected function checkFolderName(Validator $validator, string $name, ?int $parentId, ?int $ignoreId = null): void
    {
        if ($error = NameRules::error($name, 'folder name')) {
            $validator->errors()->add('name', $error);

            return;
        }
        $taken = Folder::query()->where('parent_id', $parentId)->where('name_key', mb_strtolower($name))
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists();
        if ($taken) {
            $validator->errors()->add('name', 'A folder with this name already exists here.');
        }
    }

    /** @param  int  $height  levels the moved subtree occupies, 1 for a new folder */
    protected function checkDepth(Validator $validator, ?int $parentId, int $height = 1): void
    {
        $parentDepth = $parentId === null ? 0 : app(DirectoryAccess::class)->depth($parentId);
        if ($parentDepth + $height > (int) config('directories.max_depth')) {
            $validator->errors()->add('parent_id', 'Folders can be nested at most '.(int) config('directories.max_depth').' levels deep.');
        }
    }
}
