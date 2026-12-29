<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filters of GET /documents (tracker-2-phase4-directories, requirement 7.1). Visibility is applied in the query. */
class SearchDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'folder_id' => ['nullable', 'integer'],
            'recursive' => ['nullable', 'boolean'],
            'tag' => ['nullable', 'string', 'max:30'],
            'type' => ['nullable', Rule::in(array_keys((array) config('directories.type_groups')))],
            'uploaded_by' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'project_id' => ['nullable', 'integer'],
            'sort' => ['nullable', Rule::in(['name', 'type', 'size', 'updated_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
