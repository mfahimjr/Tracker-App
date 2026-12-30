<?php

namespace App\Http\Requests;

use Closure;

/**
 * Password_Rules: 8 to 72 characters and confirmed. bcrypt reads at most 72 bytes,
 * so the upper limit is counted in bytes.
 */
class PasswordRules
{
    /**
     * @return array<int, mixed>
     */
    public static function rules(): array
    {
        return [
            'required', 'string', 'min:8', 'confirmed',
            function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password must not be longer than 72 bytes.');
                }
            },
        ];
    }
}
