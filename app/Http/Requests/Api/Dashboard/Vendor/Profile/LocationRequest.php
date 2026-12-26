<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Profile;

use App\Http\Requests\ApiMasterRequest;

class LocationRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function prepareForValidation()
    {
        $this->merge([
            'user_id' => auth('api')->id(),
        ]);
    }

    public function rules()
    {
        return [
            'lat'             => 'required|numeric',
            'lng'             => 'required|numeric',
            'name'            => 'nullable|string',
            'property_number' => 'required|string|max:255',
            'details'         => 'required|string',
            'url'             => 'nullable|string',
            'user_id'         => 'required|exists:users,id',
            'city_id'         => 'required|exists:cities,id',
            'country_id'      => 'required|exists:countries,id',
        ];
    }
}
