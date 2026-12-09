<?php

namespace App\Http\Requests;

use App\Enums\LeadTime;
use App\Enums\NotificationCategory;
use App\Enums\Theme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Spec 4.2, 4.4: partial updates; unknown channels and categories are refused.
class UpdatePreferencesRequest extends FormRequest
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
        $categories = array_column(NotificationCategory::cases(), 'value');

        return [
            'theme' => ['sometimes', Rule::enum(Theme::class)],
            'lead_time' => ['sometimes', 'integer', Rule::enum(LeadTime::class)],
            'channels' => ['sometimes', 'array:in_app,email'],
            'channels.*' => ['boolean'],
            'categories' => ['sometimes', 'array:'.implode(',', $categories)],
            'categories.*' => ['boolean'],
        ];
    }
}
