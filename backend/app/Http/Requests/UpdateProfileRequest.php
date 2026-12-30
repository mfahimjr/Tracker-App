<?php

namespace App\Http\Requests;

use App\Support\MalaysianStates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Spec 1.2 to 1.8. Role, active flag, password and id are not in the rules, so validated() drops them.
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'email', 'phone'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
        // Spec 1.7: stored trimmed and in lower case, so uniqueness ignores letter case.
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower($this->input('email'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[0-9 +()\-]*$/'],
            // tracker-2-phase4-integrations 4.2: the state used to match weather and flood alerts.
            'state' => ['sometimes', 'nullable', Rule::in(MalaysianStates::ALL)],
            'current_password' => ['nullable', 'string'],
        ];
    }

    /**
     * Spec 1.6: an email change needs the correct current password.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $email = $this->input('email');
                if ($validator->errors()->has('email') || ! is_string($email) || $email === $this->user()->email) {
                    return;
                }
                if (! Hash::check((string) $this->input('current_password'), $this->user()->password)) {
                    $validator->errors()->add('current_password', 'Enter your current password to change your email.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['phone.regex' => 'Use digits, spaces and + ( ) - only.'];
    }
}
