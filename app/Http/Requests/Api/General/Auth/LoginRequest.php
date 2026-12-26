<?php

namespace App\Http\Requests\Api\General\Auth;

use App\Enums\UserType;
use Illuminate\Validation\Rule;
use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rules\Password;

class LoginRequest extends ApiMasterRequest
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
        // For vendors, we don't validate existence here since they can use email OR username
        $authRules = ['required'];
        
        if ($this->auth_type !== 'email') {
            $authRules[] = Rule::exists('users', $this->auth_type)
                ->whereNull('deleted_at')
                ->where('user_type', $this->user_type);
        } else {
            // For vendors, just validate it's a string
            $authRules[] = 'string';
        }

        return [
            'auth'         => $authRules,
            'phone_code'   => [
                'required_if:auth_type,phone',
                'exists:countries,phone_code',
            ],
            'password'     => [
                'required',
                'string',
                Password::min(8)->max(16)
            ],
            'device_token' => 'sometimes|string',
            'device_type'  => 'sometimes|string|in:android,ios,huawei,web',
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ['auth.exists' => __('Account not found')];
    }

    public function attributes(): array
    {
        $authLabel = match ($this->auth_type) {
            'email' => __('Email'),
            'phone' => __('Phone'),
            'email_or_username' => __('Email or Username'),
            default => __('Auth'),
        };

        return [
            'phone_code'   => __('Phone Code'),
            'auth'         => $authLabel,
            'password'     => __('Password'),
            'device_token' => __('Device Token'),
            'device_type'  => __('Device Type'),
        ];
    }

    public function authorize(): bool
    {
        return true;
    }
}