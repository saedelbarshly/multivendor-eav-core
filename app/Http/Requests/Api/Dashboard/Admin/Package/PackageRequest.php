<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Package;

use App\Http\Requests\ApiMasterRequest;

class PackageRequest extends ApiMasterRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'price' => ['required', 'numeric', 'min:1','max:1000000'],
        ];

        foreach (config('translatable.locales') as $locale) {
            $rules[$locale . '.name']          = 'required|string|between:2,100';
            $rules[$locale . '.description']   = 'required|string|between:2,1000';
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'price.required' => 'Package price is required',
            'price.numeric' => 'Package price must be a number',
            'price.min' => 'Package price must be at least 0',
        ];
    }
}
