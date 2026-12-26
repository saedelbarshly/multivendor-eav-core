<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Order;

use App\Enums\ReturnStatus;
use App\Enums\InventoryType;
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
           'status'    => ['required', Rule::in([ReturnStatus::PICKED,ReturnStatus::DELIVERED])],
            'inventory_type' => ['required_if:status,' . ReturnStatus::DELIVERED->value, Rule::in(InventoryType::values())],

        ];
    }
}
