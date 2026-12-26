<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Vendor;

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
        $vendorId = $this->route('vendor')->id ?? null;

        return [
            // Media files
            'logo' => ['nullable', 'string'], // UUID from media upload
            'commercial_register_file' => ['nullable', 'string'], // UUID from media upload
            
            // Merchant basic info
            'commercial_register_number' => ['nullable', 'string', 'max:255'],
            'stock_alert_threshold' => ['nullable', 'integer', 'min:0'],
            'expiry_alert_before_days' => ['nullable', 'integer', 'min:1'],
            'iban' => ['nullable', 'string', 'max:255'],
            
            // Delivery configuration
            'delivery_type' => ['nullable', Rule::in(DeliveryType::values())],
            'delivery_cities' => ['nullable', 'array'],
            'delivery_cities.*.country_id' => ['required_with:delivery_cities', 'exists:countries,id'],
            'delivery_cities.*.city_id' => ['required_with:delivery_cities', 'exists:cities,id'],
            'delivery_cities.*.delivery_price' => ['required_with:delivery_cities', 'numeric', 'min:0'],
            
            // Translations
            'ar' => ['nullable', 'array'],
            'ar.name' => ['nullable', 'string', 'max:255'],
            'ar.description' => ['nullable', 'string'],
            'en' => ['nullable', 'array'],
            'en.name' => ['nullable', 'string', 'max:255'],
            'en.description' => ['nullable', 'string'],
            
            // Location (only update if sent)
            'location' => ['nullable', 'array'],
            'location.city_id' => ['required_with:location', 'exists:cities,id'],
            'location.lat' => ['nullable', 'numeric', 'between:-90,90'],
            'location.lng' => ['nullable', 'numeric', 'between:-180,180'],
            'location.name' => ['nullable', 'string', 'max:255'],
            'location.property_number' => ['nullable', 'string', 'max:255'],
            'location.details' => ['nullable', 'string'],
            'location.url' => ['nullable', 'url'],
            
            // Categories (only update if sent)
            'category_ids' => ['nullable', 'array', 'min:1'],
            'category_ids.*' => ['required_with:category_ids', 'exists:categories,id'],
        ];
    }

    public function messages()
    {
        return [
            'category_ids.min' => 'At least one category must be selected',
            'location.city_id.required_with' => 'City is required when providing location',
        ];
    }
}
