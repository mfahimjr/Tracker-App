<?php

namespace App\Http\Requests;

use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Spec 7.4 to 7.6: list filters. Authorisation is done by LeaveRequestPolicy in the controller.
class ListLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(LeaveStatus::class)],
            'type' => ['nullable', Rule::enum(LeaveType::class)],
            'period' => ['nullable', Rule::enum(LeavePeriod::class)],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'mine' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
