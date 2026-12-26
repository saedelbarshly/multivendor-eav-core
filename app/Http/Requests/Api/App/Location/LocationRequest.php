<?php

namespace App\Http\Requests\Api\App\Location;

use App\Http\Requests\ApiMasterRequest;
use App\Models\Country;
use Illuminate\Validation\Validator;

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
            'country_id' => Country::where(
                'phone_code',
                auth('api')->user()->phone_code
            )->first()?->id,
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
            'is_default'      => 'required|in:0,1',
            'user_id'         => 'required|exists:users,id',
            'city_id'         => 'required|exists:cities,id',
            'country_id'      => 'required|exists:countries,id',
        ];
    }
}
