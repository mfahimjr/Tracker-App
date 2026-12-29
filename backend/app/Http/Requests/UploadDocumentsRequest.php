<?php

namespace App\Http\Requests;

use App\Models\Folder;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Multi-file upload (tracker-2-phase4-directories, requirement 3.1). Per-file checks (size, type, content)
 * are reported per file by the upload batch, not here, so one bad file does not fail the request.
 */
class UploadDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Folder $folder */
        $folder = $this->route('folder');
        Gate::authorize('edit', $folder);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:200'],
            'files.*' => ['required'],
            'descriptions' => ['nullable', 'array'],
            'descriptions.*' => ['nullable', 'string', 'max:500'],
            'replace' => ['nullable', 'boolean'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $projectId = $this->input('project_id');
            if ($validator->errors()->isEmpty() && $projectId && ! $this->user()->can('view', Project::findOrFail((int) $projectId))) {
                $validator->errors()->add('project_id', 'You cannot link files to this project.');
            }
        }];
    }
}
