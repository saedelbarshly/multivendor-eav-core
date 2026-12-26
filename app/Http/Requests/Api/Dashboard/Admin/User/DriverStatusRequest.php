<?php

namespace App\Http\Requests\Api\Dashboard\Admin\User;

use App\Http\Requests\ApiMasterRequest;

class DriverStatusRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'reason' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
        ];
    }

    public function messages()
    {
        return [
            'reason.string' => __('Reason must be a string'),
            'reason.max' => __('Reason must not exceed 500 characters'),
            'notes.string' => __('Notes must be a string'),
            'notes.max' => __('Notes must not exceed 1000 characters'),
        ];
    }
}
