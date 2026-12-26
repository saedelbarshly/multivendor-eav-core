<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Profile;

use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'logo'                       => ['nullable', 'exists:media,id'],
            'commercial_register_number' => ['nullable', 'string'],
            'commercial_register_file'   => ['nullable', 'exists:media,id'],
            'billing_type'               => ['nullable', 'string', 'in:commission,subscription'],
            'email'                      => ['nullable', 'email', 'unique:users,email,' . auth()->id()],
            
            'location.country_id'        => ['nullable', 'exists:countries,id'],
            'location.city_id'           => ['nullable', 'exists:cities,id'],
            'location.lat'               => ['nullable', 'numeric'],
            'location.lng'               => ['nullable', 'numeric'],
            'location.name'              => ['nullable', 'string'],
            'location.property_number'   => ['nullable', 'string'],
            'location.details'           => ['nullable', 'string'],
            'location.url'               => ['nullable', 'string'],
        ];

        // Add translation rules for each locale
        foreach (config('translatable.locales') as $locale) {
            $rules[$locale . '.name']        = 'nullable|string|between:2,100';
            $rules[$locale . '.description'] = 'nullable|string|between:2,1000';
        }

        return $rules;
    }
}
