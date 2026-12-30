<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// tracker-2-phase2-extras, requirement 5.5. The body is stored and returned as plain text.
class StoreCommentRequest extends FormRequest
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
        return ['body' => ['required', 'string', 'min:1', 'max:2000']];
    }
}
