<?php

namespace App\Http\Requests\Api\App\DeferredInvoice;

use App\Http\Requests\ApiMasterRequest;

class UpdateIdentifyRequest extends ApiMasterRequest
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
     */
    public function rules(): array
    {
        return [
            'identify' => ['required', 'image', 'mimes:jpeg,png,jpg,pdf', 'max:5120'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'identify.required' => trans('Identification file is required'),
            'identify.image' => trans('Identification must be an image file'),
            'identify.mimes' => trans('Identification must be a file of type: jpeg, png, jpg, pdf'),
            'identify.max' => trans('Identification file size must not exceed 5MB'),
        ];
    }
}
