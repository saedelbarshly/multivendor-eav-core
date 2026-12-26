<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Wallet;

use App\Http\Requests\ApiMasterRequest;
use App\Services\General\WalletService;
use Illuminate\Validation\Validator;

class CreateWithdrawalRequest extends ApiMasterRequest
{
    protected WalletService $walletService;

    protected function prepareForValidation()
    {
        $this->walletService = new WalletService(auth('api')->user());
    }

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $availableBalance = $this->walletService->getAvailableBalance();

        return [
            'amount' => [
                'required',
                'numeric',
                'min:1',
                'max:' . $availableBalance,
            ],
            'bank_id' => [
                'nullable',
                'exists:banks,id',
                'required_without:iban',
            ],
            'iban' => [
                'nullable',
                'string',
                'required_without:bank_id',
            ],
        ];
    }

    public function withValidator(Validator $validator)
    {
        $validator->after(function ($validator) {
            $availableBalance = $this->walletService->getAvailableBalance();

            if ($this->amount > $availableBalance) {
                $validator->errors()->add('amount', __('Insufficient available balance for withdrawal.'));
            }

            // Check withdrawal attempt interval
            $withdrawalInterval = setting('withdrawal_attempt_interval'); // in days
            if ($withdrawalInterval) {
                $lastWithdrawal = auth('api')->user()->withdrawalRequests()
                    ->latest()
                    ->first();

                if ($lastWithdrawal) {
                    $daysSinceLastWithdrawal = $lastWithdrawal->created_at->diffInDays(now());
                    
                    if ($daysSinceLastWithdrawal < $withdrawalInterval) {
                        $remainingDays = $withdrawalInterval - $daysSinceLastWithdrawal;
                        $validator->errors()->add(
                            'amount',
                            __('You must wait :days days between withdrawal requests. Please try again in :remaining days.', [
                                'days' => $withdrawalInterval,
                                'remaining' => ceil($remainingDays)
                            ])
                        );
                    }
                }
            }

            // Validate that bank belongs to the user if bank_id is provided
            if ($this->bank_id) {
                $bank = auth('api')->user()->banks()->find($this->bank_id);
                if (!$bank) {
                    $validator->errors()->add('bank_id', __('The selected bank does not belong to you.'));
                } elseif (!$bank->isVerified()) {
                    $validator->errors()->add('bank_id', __('The selected bank is not verified.'));
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'amount.required' => __('The amount is required.'),
            'amount.numeric'  => __('The amount must be a valid number.'),
            'amount.min'      => __('The amount must be at least 1.'),
            'amount.max'      => __('The amount exceeds your available balance.'),
            'bank_id.exists'  => __('The selected bank does not exist.'),
            'bank_id.required_without' => __('Either bank or IBAN is required.'),
            'iban.required_without'   => __('Either bank or IBAN is required.'),
        ];
    }
}
