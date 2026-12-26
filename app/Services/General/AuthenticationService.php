<?php

namespace App\Services\General;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Guest;
use App\Models\Device;
use App\Enums\UserType;
use App\Enums\UserStatus;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Http\Requests\Api\General\Auth\RegisterRequest;
use App\Http\Resources\Api\General\ShowProfileResource;
use App\Mail\GeneralMail;

class AuthenticationService
{
    public function login(Request $request): JsonResponse
    {
        DB::beginTransaction();

        try {
            $user = $this->getUser($request);

            // Validate user existence
            if (is_null($user)) {
                return json(__('Account not found'), status: 'fail', headerStatus: 422);
            }

            // Validate password
            if (!Hash::check($request->password, $user->password)) {
                return json(__('Invalid credentials'), status: 'fail', headerStatus: 422);
            }

            // Check account status before verification
            if ($user->is_banned || $user->isBanned()) {
                DB::rollBack();
                return json(__('Account banned, please contact support'), status: 'fail', headerStatus: 403);
            }

            if (!$user->is_active) {
                DB::rollBack();
                return json(__('Account is disabled by management'), status: 'fail', headerStatus: 403);
            }

            // Check driver registration status
            if ($user->user_type === UserType::DRIVER) {
                if (!isset($user->status)) {
                    DB::rollBack();
                    return json(__('Your registration is pending approval'), status: 'fail', headerStatus: 403);
                }

                if ($user->status === UserStatus::PENDING) {
                    DB::rollBack();
                    return json(__('Your registration is pending approval. Please wait for admin approval.'), status: 'fail', headerStatus: 403);
                }

                if ($user->status === UserStatus::REJECTED) {
                    DB::rollBack();
                    return json(__('Your registration has been rejected. Please contact support for more information.'), status: 'fail', headerStatus: 403);
                }

                // Only ACCEPTED drivers can proceed
                if ($user->status !== UserStatus::ACCEPTED) {
                    DB::rollBack();
                    return json(__('Your account is not approved yet'), status: 'fail', headerStatus: 403);
                }
            }

            // Handle verification based on user type
            $verificationResponse = $this->handleUserVerification($user, $request);
            if ($verificationResponse) {
                DB::commit();
                return $verificationResponse;
            }

            // Create device record if provided
            if ($request->device_token && $request->device_type) {
                $this->createDevice($request, $user);
            }

            // Merge guest data for clients
            $this->mergeGuestData($user);

            DB::commit();

            // Generate JWT token
            $token = auth('api')->login($user);
            data_set($user, 'token', $token);

            return json(ShowProfileResource::make($user), __('Logged in successfully'));
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error('Login failed', [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString()
            ]);
            return json(__('Server error'), status: 'fail', headerStatus: 500);
        }
    }

    /**
     * Handle user verification based on user type
     * Returns JsonResponse if verification is needed, null otherwise
     */
    private function handleUserVerification(User $user, Request $request): ?JsonResponse
    {
        $needsVerification = false;
        $verificationType = null;

        // Determine if verification is needed based on user type
        if ($user->user_type == UserType::CLIENT && !$user->phone_verified_at) {
            $needsVerification = true;
            $verificationType = 'phone';
        } elseif ($user->user_type == UserType::VENDOR && !$user->email_verified_at) {
            $needsVerification = true;
            $verificationType = 'email';
        }

        // If no verification needed, return null to continue login
        if (!$needsVerification) {
            return null;
        }

        // Generate and send OTP
        $otp = generateOtp(4);

        $user->update([
            'reset_code' => $otp,
            'reset_code_expires_at' => now()->addMinutes(config('auth.code_timeout')),
        ]);

        $this->sendOtp($user, $request, $otp, 'verify');

        Log::info('Verification OTP sent', [
            'user_id' => $user->id,
            'user_type' => $user->user_type->value,
            'verification_type' => $verificationType
        ]);

        return json(ShowProfileResource::make($user), __('Please verify your account'));
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        DB::beginTransaction();

        try {
            $otp = generateOtp(4);

            // Save validated fields only. With all(), anyone could send is_super.
            $data = $request->validated();

            $user = User::query()->updateOrCreate([
                'email' => $request->email,
                'user_type' => $data['user_type'],
                'phone' => $request->phone
            ], [
                ...$data,
                'is_active' => true,
                'reset_code' => $otp,
                'reset_code_expires_at' => now()->addMinutes(config('auth.code_timeout')),
            ]);

            $this->mergeGuestData($user);

            $this->sendOtp($user, $request, $otp, 'verify');

            DB::commit();
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error($exception);
            return json(__('Server error'), status: 'fail', headerStatus: 500);
        }

        return json(__('Account created successfully, code was sent'));
    }

    /**
     * Send OTP via Email or SMS based on user type
     *
     * @param User $user
     * @param Request $request
     * @param string|null $otp
     * @param string|null $type (verify, update_password, update_email)
     */
    public function sendOtp(User $user, Request $request, ?string $otp = null, ?string $type = null): void
    {
        $userType = $request->header('user_type') ?? $user->user_type;
        $authType = UserType::authType($userType);

        if ($authType === 'email') {
            $this->sendOtpViaEmail($user, $request, $otp, $type);
        } else {
            $this->sendOtpViaSms($user, $otp, $type);
        }
    }

        /**
     * Send OTP for auth change (email or phone update)
     *
     * @param mixed $verification - The AuthenticationVerification model instance
     * @param Request $request
     * @param string|null $otp
     * @param string|null $type (update_email, update_phone)
     */
    public function sendOtpChangeAuth($verification, Request $request, ?string $otp = null, ?string $type = null): void
    {
        $authType = $verification->auth_type; // 'email' or 'phone'

        if ($authType === 'email') {
            $this->sendOtpViaEmailForChange($verification->auth, $otp, $type);
        } else {
            $this->sendOtpViaSmsForChange($verification->phone_code, $verification->auth, $otp, $type);
        }
    }

    /**
     * Send OTP via Email for auth change
     */
    private function sendOtpViaEmailForChange(string $email, ?string $otp, ?string $type): void
    {
        if (!$email) {
            Log::warning('Attempted to send email OTP but no email address available', [
                'type' => $type
            ]);
            return;
        }

        Mail::to($email)->send(new GeneralMail(
            [
                'code' => $otp,
            ],
            'otp-mail',
            "Your verification code"
        ));
    }

    /**
     * Send OTP via SMS for auth change
     */
    private function sendOtpViaSmsForChange(string $phoneCode, string $phone, ?string $otp, ?string $type): void
    {
        // TODO: Integrate SMS gateway
        Log::info('SMS OTP would be sent', [
            'phone' => $phoneCode . $phone,
            'type' => $type,
            'otp' => $otp, // Remove in production!
        ]);
    }
    

    /**
     * Send OTP via Email
     */
    private function sendOtpViaEmail(User $user, Request $request, ?string $otp, ?string $type): void
    {
        $email = $type === 'update_email' ? $request->auth : $user->email;

        if (!$email) {
            Log::warning('Attempted to send email OTP but no email address available', [
                'user_id' => $user->id,
                'type' => $type
            ]);
            return;
        }

        Mail::to($email)->send(new GeneralMail(
            [
                'code' => $otp,
            ],
            'otp-mail',
            "Your verification code"
        ));
        // $mailable = match ($type) {
        //     'verify'            => new \App\Mail\VerifyNewUser($user),
        //     'update_password'   => new \App\Mail\ForgetPassword($user),
        //     'update_email'      => new \App\Mail\UpdateEmail($user, $otp),
        //     default             => null,
        // };

        // if ($mailable) {
        //     Mail::to($email)->send($mailable);
        // }
    }

    /**
     * Send OTP via SMS
     * TODO: Implement SMS gateway integration
     */
    private function sendOtpViaSms(User $user, ?string $otp, ?string $type): void
    {
        // TODO: Integrate SMS gateway (e.g., Twilio, Vonage, local provider)
        // Example implementation:
        // $message = match ($type) {
        //     'verify' => __('Your verification code is: :otp', ['otp' => $otp]),
        //     'update_password' => __('Your password reset code is: :otp', ['otp' => $otp]),
        //     default => __('Your code is: :otp', ['otp' => $otp]),
        // };
        // SmsService::send($user->phone_code . $user->phone, $message);

        Log::info('SMS OTP would be sent', [
            'user_id' => $user->id,
            'phone' => $user->phone_code . $user->phone,
            'type' => $type,
            'otp' => $otp, // Remove in production!
        ]);
    }



    public function verify(Request $request): JsonResponse
    {
        $user = $this->getUser($request);

        try {

            DB::beginTransaction();

            if ($user->reset_code != $request->code) {

                return json(__('OTP Code is wrong'), status: 'fail', headerStatus: 422);
            }

            if (!$user->reset_code_expires_at || $user->reset_code_expires_at->isPast()) {
                DB::rollBack();
                return json(__('The verification code has expired.'), status: 'fail', headerStatus: 422);
            }

            $user->update([
                'reset_code' => null,
                'phone_verified_at' => now(),
            ]);

            if ($user->is_banned || $user->isBanned()) {
                return json(__('Account banned, please contact support'), status: 'fail', headerStatus: 403);
            }

            if ($request->device_token && $request->device_type) {
                $this->createDevice($request, $user);
            }

            $token = auth('api')->login($user);

            data_set($user, 'token', $token);

            DB::commit();

            return json(ShowProfileResource::make($user), __('Your account has been activated successfully'));
        } catch (\Exception $exception) {
            DB::rollBack();
            Log::error($exception);
            return json(__('Server error'), status: 'fail', headerStatus: 500);
        }
    }

    public function logout(Request $request): JsonResponse
    {
        try {
            $user = auth('api')->user();

            $agent_token = $request->header('agent_token');

            $user->devices()->where('agent_token', $agent_token)->update(
                [
                    'status' => false
                ]
            );
        } catch (\Exception $exception) {
            Log::error($exception);
        }

        auth("api")->logout(true);

        return json(
            __('User Logged out successfully')
        );
    }

    public function refreshToken(Request $request): JsonResponse
    {
        try {
            $user = auth('api')->user();

            if (!$user) {
                return json(__('User not authenticated'), status: 'fail', headerStatus: 401);
            }

            // Update device token if provided
            if ($request->device_token) {
                $user->devices()->updateOrCreate(
                    $request->only('device_type') + ['device_token' => $request->old_device_token],
                    $request->only('device_type', 'device_token')
                );
            }

            // Refresh JWT token
            $newToken = auth('api')->refresh();

            return json([
                'token' => $newToken,
                'token_type' => 'bearer',
                'expires_in' => auth('api')->factory()->getTTL() * 60
            ], __('Token refreshed successfully'));
        } catch (\Exception $exception) {
            Log::error($exception);
            return json(__('Could not refresh token'), status: 'fail', headerStatus: 401);
        }
    }


    public function forget(Request $request): JsonResponse
    {
        try {
            $user = $this->getUser($request);

            $otp = generateOtp(4);

            $user->update([
                'reset_code' => $otp,
                'reset_code_expires_at' => now()->addMinutes(config('auth.code_timeout'))
            ]);

            $this->sendOtp($user, $request, $otp, 'update_password');

            return json(__('Code has been sent to you.'));
        } catch (\Exception $exception) {
            Log::error($exception);
            return json(__('Server error'), status: 'fail', headerStatus: 500);
        }
    }

    public function reset(Request $request): JsonResponse
    {
        try {
            $user = $this->getUser($request);

            if ($user->reset_code_expires_at->isPast()) {
                return json(null, trans('Code expired'), 'fail', 400);
            }

            $user->update([
                'password' => $request->password,
                'reset_code' => null,
                'reset_code_expires_at' => null
            ]);

            return json(__('Password updated successfully'));
        } catch (\Exception $exception) {
            Log::error($exception);
            return json(__('Server error'), status: 'fail', headerStatus: 500);
        }
    }

    public function getUser(Request $request): ?User
    {
        $user_type = $request->header('user_type');
        $auth_type = $request->auth_type;
        $auth_value = $request->auth;

        // For vendors with email auth type, try email first, then username as fallback
        if ($user_type === UserType::VENDOR->value && $auth_type === 'email') {
            // Try email first
            $user = User::where('user_type', $user_type)
                ->where('email', $auth_value)
                ->first();
            
            // If not found by email, try username
            if (!$user) {
                $user = User::where('user_type', $user_type)
                    ->where('username', $auth_value)
                    ->first();
            }
            
            return $user;
        }

        // Handle email_or_username for other cases (backward compatibility)
        if ($auth_type === 'email_or_username') {
            return User::where('user_type', $user_type)
                ->where(function ($query) use ($auth_value) {
                    $query->where('email', $auth_value)
                          ->orWhere('username', $auth_value);
                })
                ->first();
        }

        // Handle regular auth types (email, phone)
        return User::where($auth_type, $auth_value)
            ->where('user_type', $user_type)
            ->when($request->phone_code, fn($query) => $query->where('phone_code', $request->phone_code))
            ->first();
    }

    private function createDevice(Request $request, User $user): void
    {
        try {
            $agent_token = $request->header('agent_token');
            Device::updateOrCreate(
                [
                    'agent_token' => $agent_token,
                    'user_id' => $user->id
                ],
                [
                    'device_token' => $request->device_token,
                    'device_type' => $request->device_type,
                    'status' => true
                ]
            );
        } catch (\Exception $exception) {
            Log::error($exception);
        }
    }

    /**
     * Merge guest data (cart, favorites, search) to authenticated user
     */
    private function mergeGuestData(User $user): void
    {
        if ($user->user_type !== UserType::CLIENT) {
            return;
        }

        try {
            $guest = Guest::where('token', request()->header('Agent-Token'))->first();

            if ($guest) {
                mergeGuestDataToUser($user, $guest);
            }
        } catch (\Exception $exception) {
            Log::error('Failed to merge guest data', [
                'user_id' => $user->id,
                'error' => $exception->getMessage()
            ]);
        }
    }
}
