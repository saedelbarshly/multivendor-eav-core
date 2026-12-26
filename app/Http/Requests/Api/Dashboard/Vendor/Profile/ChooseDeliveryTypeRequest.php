<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Profile;

use App\Enums\DeliveryType;
use Illuminate\Validation\Rule;
use App\Http\Requests\ApiMasterRequest;

class ChooseDeliveryTypeRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'delivery_type' => ['required', Rule::in(DeliveryType::values())],
            'delivery_cities' => ['required_if:delivery_type,' . DeliveryType::MERCHANT->value, 'array'],
            'delivery_cities.*.country_id' => ['required_with:delivery_cities', 'exists:countries,id'],
            'delivery_cities.*.city_id' => ['required_with:delivery_cities', 'exists:cities,id'],
            'delivery_cities.*.delivery_price' => ['required_with:delivery_cities', 'numeric', 'min:0'],
        ];
    }

    public function messages()
    {
        return [
            'delivery_cities.required_if' => __('Delivery cities are required when choosing merchant delivery type'),
            'delivery_cities.*.country_id.required_with' => __('Country is required for each delivery city'),
            'delivery_cities.*.city_id.required_with' => __('City is required for each delivery city'),
            'delivery_cities.*.delivery_price.required_with' => __('Delivery price is required for each delivery city'),
        ];
    }
}
