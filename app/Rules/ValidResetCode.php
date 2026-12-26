<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\DB;

class ValidResetCode implements Rule
{
    protected string $authType;
    protected string $auth;
    protected string $userType;
    protected ?string $phoneCode;
    protected string $message = '';

    public function __construct(string $authType, string $auth, string $userType, ?string $phoneCode = null)
    {
        $this->authType = $authType;
        $this->auth = $auth;
        $this->userType = $userType;
        $this->phoneCode = $phoneCode;
    }

    public function passes($attribute, $value): bool
    {
        $query = DB::table('users')
            ->where('user_type', $this->userType)
            ->whereNull('deleted_at')
            ->where($this->authType, $this->auth)
            ->where('reset_code', $value);

        // Add phone_code condition if auth type is phone
        if ($this->authType === 'phone' && $this->phoneCode) {
            $query->where('phone_code', $this->phoneCode);
        }

        $user = $query->first(['reset_code_expires_at']);

        if (!$user) {
            $this->message = __('The verification code is invalid.');
            return false;
        }

        // Check if the reset code has expired
        if ($user->reset_code_expires_at < now()) {
            $this->message = __('The verification code has expired.');
            return false;
        }

        return true;
    }

    public function message(): string
    {
        return $this->message;
    }
}
