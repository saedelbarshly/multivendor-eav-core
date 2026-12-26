<?php

namespace App\Http\Requests\Api\General\Contact;

use App\Enums\ContactType;
use App\Enums\PriorityType;
use Illuminate\Validation\Rule;
use App\Http\Requests\ApiMasterRequest;

class ContactRequest extends ApiMasterRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isTicket = $this->input('type') === ContactType::TICKET->value;

        return [
            'type' => ['required', Rule::enum(ContactType::class)],
            'priority' => ['required_if:type,' . ContactType::TICKET->value, Rule::enum(PriorityType::class)],

            'ticket_type' => [
                Rule::requiredIf($isTicket),
                Rule::in(ContactType::values())
            ],
            'subject' => [
                Rule::requiredIf($isTicket),
                'string',
                'max:255'
            ],
            'files' => ['nullable', 'array'],
            'files.*' => ['nullable', 'exists:media,id'],

            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc,dns', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'phone_code' => ['required', 'string', 'max:5'],
            'message' => ['required', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Contact type is required',
            'ticket_type.required_if' => 'Ticket type is required for support tickets',
            'subject.required_if' => 'Subject is required for support tickets',
        ];
    }
}
