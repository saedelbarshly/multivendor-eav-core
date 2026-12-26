<?php

namespace App\Http\Requests\Api\General\Auth;

use App\Enums\UserType;
use App\Http\Requests\ApiMasterRequest;
use App\Rules\ValidResetCode;
use Illuminate\Validation\Rule;

class VerifyForgetPasswordRequest extends ApiMasterRequest
{
    protected function prepareForValidation(): void
    {
        $userType = $this->header('user_type');

        $authType = UserType::authType($userType);

        $this->merge([
            'user_type' => $userType,
            'auth_type' => $authType,
        ]);
    }

    public function rules(): array
    {
        return [
            'auth'       => [
                'required',
                Rule::exists('users', $this->auth_type)
                    ->whereNull('deleted_at')
                    ->where('user_type', $this->user_type)
            ],
            'phone_code' => [
                "required_if:auth_type,phone,exists:countries,phone_code",
            ],
            'code'       => [
                'required',
                'digits_between:4,6',
                new ValidResetCode($this->auth_type, $this->auth, $this->user_type, $this->phone_code),
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'phone_code' => __('Phone Code'),
            'auth'       => __($this->auth_type === 'email' ? 'Email' : 'Phone'),
            'code'       => __('Verification Code'),
        ];
    }

    public function authorize(): bool
    {
        return true;
    }
}
