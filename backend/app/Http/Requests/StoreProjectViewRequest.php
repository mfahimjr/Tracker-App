<?php

namespace App\Http\Requests;

use App\Models\ProjectView;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Requirements 2.4, 2.6, 2.7. Also used for PATCH (rename or replace filters) through `sometimes`.
class StoreProjectViewRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Another user's view is a 403 before any validation, so its name is never probed.
        $view = $this->route('view');

        return ! $view instanceof ProjectView || $view->user_id === $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        // An empty filter set is a valid view, and "required" rejects an empty array.
        $present = $this->isMethod('POST') ? 'present' : 'sometimes';

        return [
            'name' => [$required, 'string', 'min:1', 'max:60', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || trim($value) === '') {
                    $fail('The name must not be blank.');
                }
            }],
            'filters' => [$present, 'array'],
            'filters.view' => ['sometimes', 'nullable', Rule::in(['list', 'board', 'timeline'])],
            'filters.search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filters.status' => ['sometimes', 'nullable', 'string', 'max:20'],
            'filters.stage' => ['sometimes', 'nullable', 'integer', 'between:0,9'],
            'filters.owner_id' => ['sometimes', 'nullable', 'integer'],
            'filters.client' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filters.deadline_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'filters.deadline_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'filters.sort' => ['sometimes', 'nullable', 'string', 'max:20'],
            'filters.direction' => ['sometimes', 'nullable', 'in:asc,desc'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $filters = $this->input('filters');
            if (is_array($filters) && array_diff(array_keys($filters), ProjectView::FILTER_KEYS) !== []) {
                $validator->errors()->add('filters', 'Only filter values may be saved.');
            }
            if ($validator->errors()->isNotEmpty() || ! $this->has('name')) {
                return;
            }
            $key = ProjectView::keyFor((string) $this->input('name'));
            $duplicate = ProjectView::query()->where('user_id', $this->user()->id)->where('name_key', $key)
                ->when($this->route('view'), fn ($q, $view) => $q->whereKeyNot($view->id))->exists();
            if ($duplicate) {
                $validator->errors()->add('name', 'You already have a saved view with this name.');
            }
        }];
    }
}
