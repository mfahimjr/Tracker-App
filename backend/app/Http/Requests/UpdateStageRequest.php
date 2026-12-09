<?php

namespace App\Http\Requests;

use App\Enums\StageStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Body of PATCH /api/v1/projects/{project}/stages/{stage} (spec 7.7, 7.8).
// The {stage} range (0 to 9) is checked by the route and controller, not here.
class UpdateStageRequest extends FormRequest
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
            'status' => ['required', Rule::enum(StageStatus::class)],
        ];
    }
}
