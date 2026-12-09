<?php

namespace App\Http\Requests;

use App\Enums\LeavePeriod;
use App\Enums\LeaveType;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Payload names match LeaveInput in frontend/src/api/leaves.ts. Authorisation is done by
// LeaveRequestPolicy in the controller; balance and overlap checks need the database, so they live there too.
class StoreLeaveRequest extends FormRequest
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
        // Used for both create and edit; the edit form always sends the full application.
        return [
            'user_id' => ['sometimes', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'type' => ['required', Rule::enum(LeaveType::class)],
            'period' => ['required', Rule::enum(LeavePeriod::class)],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'reason' => ['nullable', 'string', 'max:2000'],
            // Spec 11.2: PDF, JPG or PNG up to 5 MB. `mimes`/`mimetypes` check the detected content
            // type, `extensions` checks the client filename, so a renamed file fails one or the other.
            // attachment_name is set by the server from the upload, never taken from the client.
            'attachment' => [
                'nullable', 'file', 'max:5120',
                'mimes:pdf,jpg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'extensions:pdf,jpg,jpeg,png',
            ],
            'relief_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $period = $this->input('period');
                if ($period !== null && $period !== LeavePeriod::Full->value
                    && $this->filled(['from', 'to']) && $this->input('from') !== $this->input('to')) {
                    $validator->errors()->add('to', 'AM or PM leave must be a single day.');
                }
                // An application cannot span two calendar years (2.14); balances are per year.
                if ($this->filled(['from', 'to']) && ! $validator->errors()->has('from') && ! $validator->errors()->has('to')) {
                    try {
                        $sameYear = Carbon::parse($this->input('from'))->year === Carbon::parse($this->input('to'))->year;
                    } catch (\Throwable) {
                        $sameYear = true;
                    }
                    if (! $sameYear) {
                        $validator->errors()->add('to', 'Leave cannot span two calendar years. Submit a separate application for each year.');
                    }
                }
                $employee = (int) ($this->input('user_id') ?? $this->user()->id);
                if ($this->filled('relief_user_id') && (int) $this->input('relief_user_id') === $employee) {
                    $validator->errors()->add('relief_user_id', 'The relief person cannot be the applicant.');
                }
            },
        ];
    }
}
