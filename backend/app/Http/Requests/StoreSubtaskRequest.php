<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// tracker-2-phase2-extras, requirement 5.3. Authorised by TaskPolicy in the controller.
class StoreSubtaskRequest extends FormRequest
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
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'text' => [$required, 'string', 'min:1', 'max:200'],
            'done' => ['sometimes', 'boolean'],
        ];
    }
}
