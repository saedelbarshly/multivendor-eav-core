<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Order;

use App\Enums\OrderStatus;
use Illuminate\Validation\Rule;
use App\Http\Requests\ApiMasterRequest;

class UpdateOrderRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([
                OrderStatus::PROCESSING,
                OrderStatus::SHIPPED,
                OrderStatus::IN_WAREHOUSE,
                OrderStatus::DELIVERED,
                OrderStatus::RECEIVED,
                OrderStatus::CANCELLED,
            ])],
            'reason' => ['required_if:status,'.OrderStatus::CANCELLED->value, 'string', 'max:255'],
        ];
    }
}
