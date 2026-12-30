<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Spec 2.2: JPG, PNG or WebP, checked by content type and extension, at most 2 MB.
class UpdatePhotoRequest extends FormRequest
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
            'photo' => ['required', 'file', 'max:2048', 'mimetypes:image/jpeg,image/png,image/webp', 'extensions:jpg,jpeg,png,webp'],
        ];
    }
}
