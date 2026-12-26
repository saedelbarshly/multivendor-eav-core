<?php

namespace App\Http\Requests\Api\App\DeferredInvoice;

use App\Http\Requests\ApiMasterRequest;
use App\Models\Country;

class CreateDeferredInvoiceRequest extends ApiMasterRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $country = $this->getCountryByPhoneCode();
        $phoneLength = $country ? $country->phone_length : 20;

        return [
            'phone_code' => ['required', 'string', 'max:10'],
            'phone' => ['required', 'string', 'max:' . $phoneLength],
            'identity' => ['required','string', 'exists:media,id'],
        ];
    }
    

    /**
     * Get the country by phone code.
     */
    public function getCountryByPhoneCode()
    {
        $phoneCode = $this->input('phone_code');
        
        return Country::where('phone_code', $phoneCode)->active()->first();
    }
}
