<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ChecksFolderNames;
use App\Models\Folder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * tracker-2-phase4-directories, requirements 1.2, 1.4 and 2.1. Creating needs Edit on the parent. A hidden
 * parent answers 404, like a missing one.
 */
class StoreFolderRequest extends FormRequest
{
    use ChecksFolderNames;

    public function authorize(): bool
    {
        $parentId = $this->input('parent_id');
        if ($parentId === null || $parentId === '') {
            return Gate::allows('createRoot', Folder::class);
        }
        if (! is_numeric($parentId)) {
            return true;
        }
        Gate::authorize('edit', Folder::findOrFail((int) $parentId));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'parent_id' => ['nullable', 'integer'],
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
            $parentId = $this->integer('parent_id') ?: null;
            $this->checkFolderName($validator, (string) $this->input('name'), $parentId);
            $this->checkDepth($validator, $parentId);
        }];
    }
}
