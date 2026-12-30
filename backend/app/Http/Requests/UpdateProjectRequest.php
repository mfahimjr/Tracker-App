<?php

namespace App\Http\Requests;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Throwable;

// PATCH: only supplied fields are validated (spec 7.5, 7.8, 7.10, 7.11).
class UpdateProjectRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'client' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'owner_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'member_ids' => ['sometimes', 'array'],
            'member_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where('is_active', true)],
            'start' => ['sometimes', 'nullable', 'date'],
            'deadline' => ['sometimes', 'nullable', 'date'],
            'stages' => ['sometimes', 'array', 'size:'.count(LifecycleStage::cases())],
            'stages.*' => ['required', Rule::enum(StageStatus::class)],
        ];
    }

    /**
     * Merge the stored dates with the supplied ones, then compare, so a lone
     * change that breaks the order is rejected (spec 7.10).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['start', 'deadline'])) {
                return;
            }

            $project = $this->route('project');
            $stored = $project instanceof Project ? $project : null;

            $start = $this->has('start') ? $this->input('start') : $stored?->start_date;
            $deadline = $this->has('deadline') ? $this->input('deadline') : $stored?->deadline;

            if ($start === null || $deadline === null) {
                return;
            }

            try {
                $startDay = Carbon::parse($start)->startOfDay();
                $deadlineDay = Carbon::parse($deadline)->startOfDay();
            } catch (Throwable) {
                return;
            }

            if ($startDay->gt($deadlineDay)) {
                $validator->errors()->add('deadline', 'The deadline must be on or after the start date.');
            }
        }];
    }
}
