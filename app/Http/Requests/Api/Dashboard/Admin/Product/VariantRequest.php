<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Product;

use App\Http\Requests\ApiMasterRequest;
use App\Traits\ValidatesVariantFeatures;

class VariantRequest extends ApiMasterRequest
{
    use ValidatesVariantFeatures;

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
        $isCreate = $this->isMethod('POST');
        $mediaRule = $isCreate ? 'required' : 'sometimes';

        return [
            // Variant features (array of objects with feature_id and feature_value_id)
            'features' => ['required', 'array', 'min:1'],
            'features.*.feature_id' => ['required', 'distinct', 'exists:features,id'],
            'features.*.feature_value_id' => ['required', 'exists:feature_values,id'],

            // Variant details
            'sku' => ['nullable', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:255'],

            // Media
            // 'variant_main' => ['nullable', 'exists:media,id'],
            // 'variant_gallery' => ['nullable', 'array'],
            // 'variant_gallery.*' => ['exists:media,id'],

            // Price (required on create)
            'price' => [$isCreate ? 'required' : 'sometimes', 'numeric', 'min:0'],

            // Offer (optional)
            'offer' => ['nullable', 'array'],
            'offer.discount' => ['required_with:offer', 'numeric', 'between:0,99.99'],
            'offer.start_at' => ['nullable', 'date', 'after_or_equal:today'],
            'offer.end_at' => ['nullable', 'date', 'after:offer.start_at'],
            'offer.quantity' => ['nullable', 'integer', 'min:0'],

            // Inventory (required on create)
            'inventory' => [$isCreate ? 'required' : 'sometimes', 'array'],
            'inventory.initial_quantity' => ['required_with:inventory', 'integer', 'min:1', 'max:100000'],
            'inventory.batch_number' => ['required_with:inventory', 'min:1', 'max:100000'],
            'inventory.expiry_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // The checks below need valid feature rows
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $features = $this->input('features');
            $rows = [];

            foreach ($features as $index => $feature) {
                $rows["features.$index"] = $feature;
            }

            $this->validateFeatureValues($validator, $rows);
            $this->validateUniqueFeatureCombination($validator, $features);
        });
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'features.required' => trans('At least one feature must be selected for the variant.'),
            'features.*.exists' => trans('Selected feature value does not exist.'),
            'features.*.feature_id.distinct' => trans('Each feature can only be selected once per variant.'),
            'price.required'    => trans('Price is required when creating a variant.'),
            'inventory.required'=> trans('Inventory is required when creating a variant.'),
            'inventory.expiry_date.after_or_equal' => trans('The expiry date must be today or a future date.'),
            'inventory.expiry_date.date_format' => trans('The expiry date must be in Y-m-d format.'),
        ];
    }
}
