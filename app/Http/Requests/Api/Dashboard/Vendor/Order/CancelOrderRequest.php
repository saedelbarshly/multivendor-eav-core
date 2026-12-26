<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Order;

use App\Http\Requests\ApiMasterRequest;

class CancelOrderRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
