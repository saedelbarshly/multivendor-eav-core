<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Product;

use App\Http\Requests\ApiMasterRequest;

class PriceRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'price' => ['required','numeric','min:1'],
        ];
    }
}
