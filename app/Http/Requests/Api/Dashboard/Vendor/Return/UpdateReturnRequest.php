<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Return;

use App\Enums\InventoryType;
use App\Enums\ReturnStatus;
use Illuminate\Validation\Rule;
use App\Http\Requests\ApiMasterRequest;

class UpdateReturnRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status'    => ['required', Rule::in([ReturnStatus::APPROVED, ReturnStatus::REJECTED,ReturnStatus::PICKED,ReturnStatus::DELIVERED])],
            'note'      => ['required_if:status,' . ReturnStatus::REJECTED->value, 'string', 'max:255'],
            // 'shipping_cost_by' => ['required_if:status,' . ReturnStatus::APPROVED, Rule::in(UserType::VENDOR,UserType::PLATFORM,UserType::CLIENT)],
            'inventory_type' => ['required_if:status,' . ReturnStatus::DELIVERED->value, Rule::in(InventoryType::values())],

        ];
    }
}
