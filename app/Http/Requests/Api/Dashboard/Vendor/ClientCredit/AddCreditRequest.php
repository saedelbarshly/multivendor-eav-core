<?php

namespace App\Http\Requests\Api\Dashboard\Vendor\ClientCredit;

use App\Http\Requests\ApiMasterRequest;

class AddCreditRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'credit_limit' => ['required', 'numeric', 'min:1', 'max:999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
