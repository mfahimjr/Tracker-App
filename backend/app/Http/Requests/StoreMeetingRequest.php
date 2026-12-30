<?php

namespace App\Http\Requests;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create or edit a meeting (tracker-2-phase4-ai, requirement 8). Times are entered as Malaysian wall-clock
 * time (YYYY-MM-DDTHH:mm) and stored in UTC. The transcript and the summary are separate fields.
 */
class StoreMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['title', 'location'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'max:200'],
            'starts_at' => [$required, 'string', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['nullable', 'string', 'date_format:Y-m-d\TH:i'],
            'location' => ['nullable', 'string', 'max:300'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'agenda' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['scheduled', 'completed'])],
            'attendee_user_ids' => ['sometimes', 'array', 'max:50'],
            'attendee_user_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where('is_active', true)],
            'attendee_contact_ids' => ['sometimes', 'array', 'max:50'],
            'attendee_contact_ids.*' => ['integer', 'distinct', Rule::exists('contacts', 'id')],
            'transcript' => ['sometimes', 'nullable', 'string', 'max:'.(int) config('ai.meeting.max_transcript_chars')],
            'summary' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'decisions' => ['sometimes', 'nullable', 'array', 'max:30'],
            'decisions.*' => ['string', 'max:500'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $starts = $this->localToUtc('starts_at');
            $ends = $this->localToUtc('ends_at');
            if ($starts && $ends && $ends->lessThan($starts)) {
                $validator->errors()->add('ends_at', 'The end must be after the start.');
            }
            $projectId = $this->input('project_id');
            if ($projectId && ! $this->user()->can('view', Project::findOrFail((int) $projectId))) {
                $validator->errors()->add('project_id', 'You cannot link meetings to this project.');
            }
        }];
    }

    public function localToUtc(string $key): ?CarbonImmutable
    {
        $value = $this->input($key);

        return is_string($value) && $value !== ''
            ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $value, config('app.display_timezone'))->startOfMinute()->utc()
            : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'starts_at.date_format' => 'Enter the start as YYYY-MM-DDTHH:mm.',
            'ends_at.date_format' => 'Enter the end as YYYY-MM-DDTHH:mm.',
            'attendee_user_ids.*.exists' => 'Choose active colleagues.',
        ];
    }
}
