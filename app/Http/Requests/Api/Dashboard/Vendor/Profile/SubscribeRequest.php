<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Profile;

use App\Models\Package;
use App\Enums\PaymentMethod;
use Illuminate\Validation\Rule;
use App\Services\General\WalletService;
use Illuminate\Validation\Validator;
use App\Http\Requests\ApiMasterRequest;

class SubscribeRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'package_id' => [
                'nullable',
                'exists:packages,id,is_active,1',
            ],
            'payment_method' => [
                'required',
                Rule::in([PaymentMethod::WALLET, PaymentMethod::ONLINE]),
            ],
        ];
    }

    public function withValidator(Validator $validator)
    {
        $validator->after(function ($validator) {
            $user = auth('api')->user();
            $paymentMethod = $this->payment_method;
            $package = $this->package_id ? Package::find($this->package_id) : null;
            
            // Determine the subscription amount
            $amount = $package ? $package->price : setting('merchant_monthly_subscription_fee');
            
            if ($amount <= 0) {
                $validator->errors()->add('amount', __('Invalid subscription amount.'));
                return;
            }

            if ($paymentMethod === PaymentMethod::WALLET->value) {
                $walletService = WalletService::make($user);
                if ($walletService->getAvailableBalance() < $amount) {
                    $validator->errors()->add('amount', __('Insufficient wallet balance.'));
                }
            }
        });
    }

    public function messages()
    {
        return [
            'package_id.exists' => __('Package not found'),
        ];
    }
}
