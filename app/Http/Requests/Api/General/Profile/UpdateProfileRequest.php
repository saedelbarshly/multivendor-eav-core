<?php

namespace App\Http\Requests\Api\General\Profile;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends ApiMasterRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name'      => 'sometimes|nullable|string',
            'username'  => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('users', 'username')->ignore(auth()->id())],
            'avatar'    => ['sometimes', 'nullable', 'string', 'exists:media,id'],
            'birthday'  => 'sometimes|nullable|date_format:Y-m-d',

            // Merchant data
            'logo'                          => ['sometimes', 'nullable', 'string', 'exists:media,id'],
            'banner'                        => ['sometimes', 'nullable', 'string', 'exists:media,id'],
            // 'commercial_register_number'    => 'sometimes|nullable|string|max:255',
            // 'commercial_register_file'      => ['sometimes', 'nullable', 'string', 'exists:media,id'],
            'stock_alert_threshold'         => 'sometimes|nullable|integer|min:0',

            // Merchant translations
            'ar'                => 'sometimes|nullable|array',
            'ar.name'           => 'required_with:ar|string|max:255',
            'ar.description'    => 'nullable|string',
            'en'                => 'sometimes|nullable|array',
            'en.name'           => 'required_with:en|string|max:255',
            'en.description'    => 'nullable|string',
        ];
    }

    public function attributes(): array
    {
        return [
            'name'                          => __('Name'),
            'avatar'                        => __('Avatar'),
            'birthday'                      => __('Birthday'),
            'logo'                          => __('Logo'),
            'banner'                        => __('Banner'),
            'commercial_register_number'    => __('Commercial Register Number'),
            'commercial_register_file'      => __('Commercial Register File'),
            'stock_alert_threshold'         => __('Stock Alert Threshold'),
            'ar.name'                       => __('Name (Arabic)'),
            'ar.description'                => __('Description (Arabic)'),
            'en.name'                       => __('Name (English)'),
            'en.description'                => __('Description (English)'),
        ];
    }
}
