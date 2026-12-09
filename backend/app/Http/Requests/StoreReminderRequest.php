<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create and edit a Reminder (spec 9.2, 9.6 to 9.8). remind_at is wall-clock time in
 * the Display_Timezone, `YYYY-MM-DDTHH:mm`; remindAtUtc() gives the UTC instant (spec 8.3).
 */
class StoreReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('text'))) {
            $this->merge(['text' => trim($this->input('text'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'text' => [$required, 'string', 'max:500'],
            'recipient_id' => [$required, 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'remind_at' => [$required, 'string', 'date_format:Y-m-d\TH:i'],
            'send_email' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('remind_at') || ! $this->has('remind_at')) {
                    return;
                }
                if ($this->remindAtUtc()->lessThanOrEqualTo(now())) {
                    $validator->errors()->add('remind_at', 'Choose a time in the future.');
                }
            },
        ];
    }

    public function remindAtUtc(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('remind_at'), config('app.display_timezone'))
            ->startOfMinute()->utc();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'recipient_id.exists' => 'Choose an active colleague.',
            'remind_at.date_format' => 'Enter the date and time as YYYY-MM-DDTHH:mm.',
        ];
    }
}
