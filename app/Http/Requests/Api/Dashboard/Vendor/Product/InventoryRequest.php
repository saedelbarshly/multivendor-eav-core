<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Product;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;

class InventoryRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'batch_number'     => ['nullable', 'string', 'max:255'],
            'expiry_date'      => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'initial_quantity' => ['required', 'integer', 'min:1'],
        ];
    }

     public function messages(): array
    {
        return [
            'expiry_date.after_or_equal' => trans('The expiry date must be today or a future date.'),
            'expiry_date.date_format'    => trans('The expiry date must be in Y-m-d format.'),
        ];
    }
}
