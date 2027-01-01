<?php

namespace App\Http\Requests\Api\Dashboard\Admin\DriverCash;

use App\Http\Requests\ApiMasterRequest;

class HandoverRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'note'   => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'amount' => __('Amount'),
            'note'   => __('Note'),
        ];
    }
}
