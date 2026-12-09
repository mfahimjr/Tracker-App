<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

// Spec 3: the current password, then a new one that meets the Password_Rules and differs from it.
class UpdatePasswordRequest extends FormRequest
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
            'current_password' => ['required', 'string'],
            'password' => PasswordRules::rules(),
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! Hash::check((string) $this->input('current_password'), $this->user()->password)) {
                    $validator->errors()->add('current_password', 'The current password is incorrect.');

                    return;
                }
                if (! $validator->errors()->has('password') && $this->input('password') === $this->input('current_password')) {
                    $validator->errors()->add('password', 'Choose a password different from your current one.');
                }
            },
        ];
    }
}
