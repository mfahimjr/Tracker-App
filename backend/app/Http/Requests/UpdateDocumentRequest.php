<?php

namespace App\Http\Requests;

use App\Models\Document;
use App\Models\Project;
use App\Support\NameRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Name, description, tags and project of a Document (tracker-2-phase4-directories, requirements 6.1 to 6.3).
 */
class UpdateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Document $document */
        $document = $this->route('document');
        Gate::authorize('edit', $document);

        return true;
    }

    /** Names are trimmed. Tags are trimmed, lowercased and de-duplicated before the count is checked. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => NameRules::clean($this->input('name'))]);
        }
        $tags = $this->input('tags');
        if (is_array($tags) && collect($tags)->every(fn ($t) => is_string($t))) {
            $normal = array_map(fn (string $t) => mb_strtolower(trim($t)), $tags);
            $this->merge(['tags' => array_values(array_unique($normal))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string'],
            'description' => ['nullable', 'string', 'max:500'],
            'tags' => ['sometimes', 'array', 'max:10'],
            'tags.*' => ['required', 'string', 'min:1', 'max:30'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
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
            /** @var Document $document */
            $document = $this->route('document');
            if ($this->has('name')) {
                $name = (string) $this->input('name');
                if ($error = NameRules::error($name, 'file name')) {
                    $validator->errors()->add('name', $error);
                } elseif (Document::query()->where('folder_id', $document->folder_id)->where('name_key', mb_strtolower($name))->whereKeyNot($document->id)->exists()) {
                    $validator->errors()->add('name', 'A file with this name already exists in this folder.');
                }
            }
            $projectId = $this->input('project_id');
            if ($projectId && (int) $projectId !== $document->project_id && ! $this->user()->can('view', Project::findOrFail((int) $projectId))) {
                $validator->errors()->add('project_id', 'You cannot link files to this project.');
            }
        }];
    }
}
