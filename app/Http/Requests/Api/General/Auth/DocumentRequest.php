<?php

namespace App\Http\Requests\Api\General\Auth;

use App\Http\Requests\ApiMasterRequest;

class DocumentRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'token'                => 'required|string',
            'national_id'          =>  ['required','string', 'exists:media,id'],
            'license'              =>  ['required','string', 'exists:media,id'],
            'vehicle_registration' =>  ['required','string', 'exists:media,id'],
            'plate_number'         => ['required', 'string', 'unique:drivers,plate_number'],
            'iban'                 =>  ['sometimes','string'], 
            'vehicle_image'        =>  ['required','string', 'exists:media,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'token'                => __('Token'),
            'national_id'          => __('National ID'),
            'license'              => __('License'),
            'vehicle_registration' => __('Vehicle Registration'),
            'plate_number'         => __('Plate Number'),
            'vehicle_image'        => __('Vehicle Image'),
        ];
    }

    public function messages(): array
    {
        return [
            'plate_number.unique' => __('This plate number is already registered to another driver'),
        ];
    }
}