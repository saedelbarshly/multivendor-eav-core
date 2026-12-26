<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Order;

use App\Enums\ReturnStatus;
use App\Enums\InventoryType;
use Illuminate\Validation\Rule;
use App\Http\Requests\ApiMasterRequest;

class CancelSubOrderRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
          'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
