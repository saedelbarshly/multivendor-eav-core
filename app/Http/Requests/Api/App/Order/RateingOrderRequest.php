<?php

namespace App\Http\Requests\Api\App\Order;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;

class RateingOrderRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'order_group_id'  => ['required', Rule::exists('order_groups', 'id')->where('client_id', auth('api')->id())],
            'rateable_id'   => 'required|integer',
            'rateable_type' => 'required|in:product,vendor,driver',
            'rating'        => 'required|integer|min:1|max:5',
            'review'        => 'nullable|string',
        ];
    }
}
