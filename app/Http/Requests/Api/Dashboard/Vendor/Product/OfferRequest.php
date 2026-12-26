<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Product;

use App\Http\Requests\ApiMasterRequest;

class OfferRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'discount' => ['required', 'numeric', 'between:0,99.99'],
            'start_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'end_at'   => ['required', 'date_format:Y-m-d', 'after:start_at'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ];
    }

    public function messages(): array
    {
        return [
            'discount.required' => __('Discount is required'),
            'discount.numeric' => __('Discount must be a number'),
            'discount.between' => __('Discount must be between 0 and 99.99'),
            'start_at.required' => __('Start date is required'),
            'start_at.date_format' => __('Start date must be in Y-m-d format'),
            'start_at.after_or_equal' => __('Start date must be today or later'),
            'end_at.required' => __('End date is required'),
            'end_at.date_format' => __('End date must be in Y-m-d format'),
            'end_at.after' => __('End date must be after start date'),
            'quantity.integer' => __('Quantity must be an integer'),
            'quantity.min' => __('Quantity must be at least 1'),
            'quantity.max' => __('Quantity cannot exceed 100000'),
        ];
    }
}
