<?php

namespace App\Http\Requests\Api\General\Profile;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateAuthRequest extends ApiMasterRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

     protected function prepareForValidation()
    {
        if (empty($this->input('auth_type'))) {
            throw ValidationException::withMessages([
                'auth_type' => 'Auth type is required.',
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $authType = $this->input('auth_type');

        $user_type = request()->header('user_type');

        return [
            'auth_type'  => 'required|in:email,phone',
            'auth'       => [
                'required',
                $authType === 'email' ? 'email:dns,rfc' : 'numeric',

                Rule::unique('users', $authType)
                    ->where('user_type', $user_type)
                    ->whereNull('deleted_at')
                    ->ignore(auth('api')->id()),
                Rule::exists('authentication_verifications', 'auth')
                    ->where('user_id', auth('api')->id())
                    ->where('auth_type', $authType)
                    ->where('reset_code', $this->input('code')),
            ],
            'phone_code' => [
                "required_if:auth_type,phone",
                "exists:countries,phone_code",
            ],
            'code'       => [
                'required',
                'digits_between:4,6',
                Rule::exists('authentication_verifications', 'reset_code')
                    ->where('user_id', auth('api')->id())
                    ->where('auth_type', $authType)
                    ->where('auth', $this->auth)
                    ->where(fn ($query) => $query->where('reset_code_expires_at', '>', now())),
            ]
        ];
    }

    public function messages(): array
    {
        return [
            'code.exists' => trans('The verification code is invalid or has expired.'),
            'auth.exists' => trans('The verification code not correct.'),
        ];
    }
}
