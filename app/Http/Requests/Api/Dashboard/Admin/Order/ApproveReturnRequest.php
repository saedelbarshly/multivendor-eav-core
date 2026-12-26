<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Order;

use App\Enums\UserType;
use App\Enums\ReturnStatus;
use Illuminate\Validation\Rule;
use App\Http\Requests\ApiMasterRequest;

class ApproveReturnRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'is_admin_approved' => ['required', 'boolean'],
            'status'            => ['sometimes', Rule::in([ReturnStatus::APPROVED->value, ReturnStatus::REJECTED->value])],
            'admin_note'        => ['nullable', 'string', 'max:500'],
            'shipping_cost_by'  => ['required_if:status,' . ReturnStatus::APPROVED->value, Rule::in([UserType::VENDOR->value, UserType::PLATFORM->value, UserType::CLIENT->value])],
        ];
    }
}
