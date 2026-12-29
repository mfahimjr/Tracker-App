<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// tracker-2-phase2-extras, requirements 7.2 and 7.4. The real image type is checked by ImageStore.
class StoreContactPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        // 403 before validation, so a non-owner learns nothing about the upload rules.
        return $this->user()->can('managePhoto', $this->route('contact'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['photo' => ['required', 'file', 'max:2048']];
    }
}
