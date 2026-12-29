<?php

namespace App\Http\Requests;

use App\Http\Controllers\ProjectController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// tracker-2-phase2-extras, requirement 2.1: filter and sort allow-list for GET /api/v1/projects.
class ProjectIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        // ProjectController::index authorises through ProjectPolicy.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:20'],
            'stage' => ['nullable', 'integer', 'between:0,9'],
            'owner' => ['nullable', 'integer'],
            'owner_id' => ['nullable', 'integer'],
            'client' => ['nullable', 'string', 'max:255'],
            'deadline_from' => ['nullable', 'date_format:Y-m-d'],
            'deadline_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:deadline_from'],
            'sort' => ['nullable', 'string', Rule::in(array_keys(ProjectController::SORTS))],
            'direction' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
