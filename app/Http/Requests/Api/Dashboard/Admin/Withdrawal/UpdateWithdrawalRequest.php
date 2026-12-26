<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Withdrawal;

use App\Http\Requests\ApiMasterRequest;
use App\Enums\WithdrawalStatus;
use Illuminate\Validation\Rule;

class UpdateWithdrawalRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'status' => [
                'required',
                Rule::in([WithdrawalStatus::APPROVED->value, WithdrawalStatus::REJECTED->value]),
            ],
            'admin_note' => [
                'required_if:status,' . WithdrawalStatus::REJECTED->value,
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => __('The status is required.'),
            'status.in' => __('The status must be either approved or rejected.'),
            'admin_note.required_if' => __('Admin note is required when rejecting a withdrawal request.'),
            'admin_note.max' => __('Admin note cannot exceed 1000 characters.'),
        ];
    }
}
