<?php

namespace App\Http\Requests;

use App\Support\DashboardAnalytics;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// tracker-2-phase2-extras, requirement 6.1.
class DashboardAnalyticsRequest extends FormRequest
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
        return ['range' => ['nullable', 'string', Rule::in(DashboardAnalytics::RANGES)]];
    }
}
