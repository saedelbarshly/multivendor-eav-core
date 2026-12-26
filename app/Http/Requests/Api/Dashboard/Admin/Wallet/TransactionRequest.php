<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Wallet;

use App\Enums\WalletTransactionType;
use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;

class TransactionRequest extends ApiMasterRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id'   => ['required', 'integer', 'exists:users,id'],
            'type'      => ['required', 'string', Rule::in([WalletTransactionType::DEPOSIT->value, WalletTransactionType::WITHDRAWAL->value])],
            'amount'    => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'reference' => ['nullable', 'string', 'max:255'],
            'note'      => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'user_id' => __('User'),
            'type' => __('Transaction Type'),
            'amount' => __('Amount'),
            'reference' => __('Reference'),
            'note' => __('Note'),
        ];
    }
}
