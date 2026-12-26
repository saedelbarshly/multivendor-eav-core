<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Profile;

use App\Http\Requests\ApiMasterRequest;

class ChooseCategoriesRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'category_ids' => 'required|array|min:1',
            'category_ids.*' => 'required|exists:categories,id',
        ];
    }
}
