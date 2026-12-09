<?php

namespace App\Http\Requests;

use App\Models\Invitation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Spec 23.3, 23.4, 23.6, 23.7.
class StoreInvitationRequest extends FormRequest
{
    /** Spec 23.5: Staff get 403 before any validation. */
    public function authorize(): bool
    {
        return $this->user()->can('create', Invitation::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in(['Admin', 'Staff'])],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('email')) {
                    return;
                }
                // Pending or Expired: an open invitation already exists for this address.
                if (Invitation::query()->open()->where('email', $this->input('email'))->exists()) {
                    $validator->errors()->add('email', 'An invitation for this email is already open. Resend it instead.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'This email already belongs to an account.',
            'role.in' => 'Invite as Admin or Staff.',
        ];
    }
}
