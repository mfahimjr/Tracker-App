<?php

namespace App\Http\Requests;

use App\Enums\WorkPlace;
use App\Support\LocationVerifier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Master prompt section 10, Clock-in workflow. The server records the timestamp; the client
// sends only what the browser measured. The map link is required for On site (original rule).
class ClockInRequest extends FormRequest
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
            'place' => ['required', Rule::enum(WorkPlace::class)],
            'work_location_id' => ['nullable', 'integer', Rule::exists('work_locations', 'id')->where('is_active', true)],
            'site_name' => ['nullable', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'map_link' => [
                Rule::requiredIf($this->input('place') === WorkPlace::OnSite->value),
                'nullable', 'string', 'max:500', 'url:https', 'regex:'.LocationVerifier::GOOGLE_MAPS_PATTERN,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'map_link.required' => 'Paste the Google Maps link of your on-site location.',
            'map_link.regex' => 'Enter a valid Google Maps link, for example https://maps.app.goo.gl/...',
            'map_link.url' => 'Enter a valid Google Maps link, for example https://maps.app.goo.gl/...',
        ];
    }
}
