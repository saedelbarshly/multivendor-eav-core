<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\Profile;

use App\Enums\BillingType;
use Illuminate\Validation\Rule;
use App\Http\Requests\ApiMasterRequest;

class ChooseBillingTypeRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'billing_type' => ['required', Rule::in(BillingType::values())],
            'expiry_alert_before_days' => ['nullable', 'integer', 'min:1','max:7', 'required_if:billing_type,subscription'],
        ];
    }
}
