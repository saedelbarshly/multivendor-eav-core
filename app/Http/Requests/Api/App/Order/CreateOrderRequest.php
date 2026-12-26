<?php

namespace App\Http\Requests\Api\App\Order;

use App\Enums\DeliveryMethod;
use App\Enums\PaymentMethod;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;
use App\Http\Requests\ApiMasterRequest;

class CreateOrderRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'location_id'       => [
                'required',
                Rule::exists('locations', 'id')->where(function ($query) {
                    $query->where('user_id', auth('api')->id());
                }),
            ],
            'distance'          => ['nullable', 'numeric', 'min:0'],
            'route'             => ['sometimes', 'nullable', 'string'],
            'delivery_method'   => ['required', new Enum(DeliveryMethod::class)],
            'coupon_code'       => ['sometimes', 'string', 'exists:coupons,code'],
            'payment_method'    => ['required', Rule::in(PaymentMethod::values())],
            'phone_code'        => ['sometimes', 'nullable', 'string', 'max:10'],
            'phone'             => ['sometimes', 'nullable', 'string', 'max:20'],

        ];
    }

    public function withValidator(Validator $validator)
    {
        $validator->after(function ($validator) {
            $method = $this->payment_method;
            
            // Skip setting check for deferred payment method
            // Deferred payment availability is checked based on user's deferred invoice status
            if ($method === PaymentMethod::DEFERRED->value) {
                return;
            }
            
            // For other payment methods, check if they're enabled in settings
            if ($method && setting($method) != 1) {
                $validator->errors()->add('payment_method', trans('The selected payment method is not available.'));
            }
        });
    }


    public function messages()
    {
        return [
            'location_id.required'     => trans('Location is required'),
            'payment_method.required'  => trans('Payment method is required'),
        ];
    }
}
