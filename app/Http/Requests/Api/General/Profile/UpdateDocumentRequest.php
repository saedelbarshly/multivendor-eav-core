<?php

namespace App\Http\Requests\Api\General\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDocumentRequest extends FormRequest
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
        $userId = auth('api')->id();

        return [
            'national_id' => ['nullable', 'string', 'exists:media,id'],
            'license' => ['nullable', 'string', 'exists:media,id'],
            'vehicle_registration' => ['nullable', 'string', 'exists:media,id'],
            'vehicle_image' => ['nullable', 'string', 'exists:media,id'],
            'plate_number' => [
                'required', 
                'string', 
                'max:255',
                'unique:drivers,plate_number,' . $userId . ',user_id'
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array
     */
    public function messages(): array
    {
        return [
            'plate_number.required' => __('Plate number is required'),
            'plate_number.unique' => __('This plate number is already registered to another driver'),
            'national_id.exists' => __('Invalid national ID media'),
            'license.exists' => __('Invalid license media'),
            'vehicle_registration.exists' => __('Invalid vehicle registration media'),
            'vehicle_image.exists' => __('Invalid vehicle image media'),
        ];
    }
}
