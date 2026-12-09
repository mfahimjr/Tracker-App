<?php

namespace App\Http\Requests;

use App\Enums\ContactGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Payload names match ContactInput in frontend/src/api/contacts.ts. Used for create and edit.
class StoreContactRequest extends FormRequest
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
            'group' => ['required', Rule::enum(ContactGroup::class)],
            'name' => ['required', 'string', 'max:150'],
            'designation' => ['nullable', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-\s.]*$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'organisation' => ['nullable', 'string', 'max:150'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'tags' => ['sometimes', 'array', 'max:10'],
            'tags.*' => ['string', 'max:30', 'distinct'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'manager_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'project_ids' => ['sometimes', 'array'],
            'project_ids.*' => ['integer', 'distinct', 'exists:projects,id'],
            'last_interaction_at' => ['nullable', 'date'],
            'archived' => ['sometimes', 'boolean'],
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
