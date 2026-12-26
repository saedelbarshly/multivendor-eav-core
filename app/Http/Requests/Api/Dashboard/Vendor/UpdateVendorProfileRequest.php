<?php

namespace App\Http\Requests\Api\Dashboard\Vendor;

use App\Enums\DeliveryType;
use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;

class UpdateVendorProfileRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $userId = auth()->id();

        return [
            // User basic info (vendors can update these)
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => ['sometimes', 'string', Rule::unique('users', 'phone')->ignore($userId)],
            'phone_code' => ['nullable', 'string'],
            
            // Merchant info (vendors can update these)
            'store_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            
            // Categories (only if can_change_categories is true - validated in controller)
            'category_ids' => ['sometimes', 'array', 'min:1'],
            'category_ids.*' => ['required_with:category_ids', 'exists:categories,id'],
            
            // Delivery cities (only for delivery_by_vendor)
            'delivery_cities' => ['sometimes', 'array'],
            'delivery_cities.*.country_id' => ['required_with:delivery_cities', 'exists:countries,id'],
            'delivery_cities.*.city_id' => ['required_with:delivery_cities', 'exists:cities,id'],
            'delivery_cities.*.delivery_price' => ['required_with:delivery_cities', 'numeric', 'min:0'],
            
            // Delivery type (vendors can update this)
            'delivery_type' => ['sometimes', Rule::in(DeliveryType::values())],
            
            // Translations
            'ar.name' => ['nullable', 'string', 'max:255'],
            'ar.description' => ['nullable', 'string'],
            'en.name' => ['nullable', 'string', 'max:255'],
            'en.description' => ['nullable', 'string'],
            
            // Location
            'location.address' => ['nullable', 'string'],
            'location.latitude' => ['nullable', 'numeric'],
            'location.longitude' => ['nullable', 'numeric'],
            'location.country_id' => ['nullable', 'exists:countries,id'],
            'location.city_id' => ['nullable', 'exists:cities,id'],
        ];
    }

    public function messages()
    {
        return [
            'category_ids.min' => 'At least one category must be selected',
            'delivery_cities.required_if' => 'Delivery cities are required when delivery is handled by vendor',
        ];
    }
}
