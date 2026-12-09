<?php

namespace App\Http\Requests;

use App\Enums\LeaveType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Spec 8.5, 8.9, 8.10. Manager-only authorisation is done in the controller via the policy; the
// "not below used + pending" check (8.7) needs the database, so it lives there too.
class StoreLeaveEntitlementRequest extends FormRequest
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
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'year' => ['required', 'integer', 'between:2000,2100'],
            // Unpaid has no cap, so it has no Entitlement (8.10).
            'type' => ['required', Rule::enum(LeaveType::class), Rule::notIn([LeaveType::Unpaid->value])],
            'days' => [
                'required',
                'numeric',
                'min:0',
                'max:365',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_numeric($value) && fmod((float) $value * 2, 1.0) !== 0.0) {
                        $fail('The days must be a multiple of 0.5.');
                    }
                },
            ],
        ];
    }
}
