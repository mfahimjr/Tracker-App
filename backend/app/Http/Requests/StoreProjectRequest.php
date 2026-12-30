<?php

namespace App\Http\Requests;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Payload names match frontend/src/api/projects.ts fromProject() (spec 7.4, 7.8, 7.10, 7.11).
// Authorisation is done by ProjectPolicy in the controller.
class StoreProjectRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'client' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'member_ids' => ['sometimes', 'array'],
            'member_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where('is_active', true)],
            'start' => ['nullable', 'date'],
            // Only compared when start is present; a null start has nothing to compare.
            'deadline' => ['nullable', 'date', 'after_or_equal:start'],
            'stages' => ['sometimes', 'array', 'size:'.count(LifecycleStage::cases())],
            'stages.*' => ['required', Rule::enum(StageStatus::class)],
        ];
    }
}
