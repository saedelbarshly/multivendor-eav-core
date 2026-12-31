<?php

namespace App\Http\Requests\Api\App\Order;

use App\Models\Order;
use Illuminate\Validation\Validator;
use App\Http\Requests\ApiMasterRequest;

class CancelOrderRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'reason' => ['sometimes', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator)
    {
        $validator->after(function ($validator) {
            $order_id = $this->route('id');

            $order = Order::with('orderGroup')->find($order_id);

            if (!$order) {
                $validator->errors()->add('order_id', __('Order not found'));
                return;
            }

            if (!$order->orderGroup->can_cancel) {
                $validator->errors()->add('order_id', __('This order cannot be cancelled because a coupon or deferred payment was used'));
            }
        });
    }
}
