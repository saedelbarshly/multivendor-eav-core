<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Profile;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;

class BankRequest extends ApiMasterRequest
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
        $userId = auth('api')->id();
        $bankId = $this->route('bank'); // For update, get bank ID from route

        return [
            'bank_name' => ['sometimes', 'string', 'max:255'],
            'iban' => [
                'required',
                'string',
                'regex:/^SA[0-9]{22}$/',
                'size:24',
                Rule::unique('banks', 'iban')->ignore($bankId)->where(function ($query) use ($userId) {
                    return $query->where('user_id', '!=', $userId);
                }),
            ],
            'account_holder_name' => ['sometimes', 'string', 'max:255'],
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
            'bank_name' => __('Bank Name'),
            'iban' => __('IBAN'),
            'account_holder_name' => __('Account Holder Name'),
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'iban.regex' => __('The IBAN format is invalid. Saudi IBAN must start with SA followed by 22 digits (e.g., SA0380000000608010167519).'),
            'iban.size' => __('Saudi IBAN must be exactly 24 characters long.'),
            'iban.unique' => __('This IBAN is already registered.'),
        ];
    }
}
