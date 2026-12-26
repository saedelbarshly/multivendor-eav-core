<?php

namespace App\Http\Requests\Api\App\Product;

use App\Http\Requests\ApiMasterRequest;

class FavoriteFilterRequest extends ApiMasterRequest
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
            'filters.type' => 'nullable|in:vendor,category',
            'filters.id'   => 'nullable|integer|required_if:filters.type,category',
        ];
    }


    public function attributes(): array
    {
        return [
            'filters.type' => __('Type'),
            'filters.id'   => __('Category Id'),
        ];
    }
}
