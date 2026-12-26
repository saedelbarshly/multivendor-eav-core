<?php

namespace App\Http\Requests\Api\Dashboard\Admin\DeferredInvoice;

use App\Http\Requests\ApiMasterRequest;

class RejectDeferredInvoiceRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'notes' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
