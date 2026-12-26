<?php

namespace App\Http\Requests\Api\App\Product;

use App\Http\Requests\ApiMasterRequest;

class FavoriteRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'favoritable_id'    =>'required|numeric',
            'favoritable_type'  => 'required|string|in:vendor,product',
        ];
    }
}
