<?php

namespace App\Http\Requests\Api\General\Contact;

use App\Http\Requests\ApiMasterRequest;
class ContactReplyRequest extends ApiMasterRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'contact_id'    => 'required|exists:contacts,id',
            'reply'         => 'required|string|between:2,100000',
            'files'         => 'nullable|array',
            'files.*'    => 'required|exists:media,id',
        ];
    }
}
