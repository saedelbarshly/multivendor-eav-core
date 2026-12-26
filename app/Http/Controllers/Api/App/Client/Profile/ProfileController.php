<?php

namespace App\Http\Controllers\Api\App\Client\Profile;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use App\Services\General\AuthenticationService;
use App\Http\Resources\Api\General\ShowProfileResource;
use App\Http\Requests\Api\General\Profile\EditAuthRequest;
use App\Http\Requests\Api\General\Profile\UpdateAuthRequest;
use App\Http\Requests\Api\General\Profile\UpdateProfileRequest;
use App\Http\Requests\Api\General\Profile\UpdatePasswordRequest;
use App\Models\User;

class ProfileController extends Controller
{
    private $user;

    public function __construct(Request $request)
    {
        $this->user = User::find(auth('api')->id());
    }

    public function show(Request $request): JsonResponse
    {
        return json(ShowProfileResource::make($this->user));
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $this->user->update($request->only('password'));
        return json(ShowProfileResource::make($this->user->refresh()), __('Password was updated successfully'));
    }

    public function sendOtp(EditAuthRequest $request): JsonResponse
    {
        $authService = new AuthenticationService();
        $authType = $request->auth_type;
        $authValue = $request->auth;

        $otp = generateOtp(4);

        // Build the where conditions
        $whereConditions = ['user_id' => $this->user->id];
        
        // Build the update data
        $updateData = [
            'auth_type' => $authType,
            'auth' => $authValue,
            'reset_code' => $otp,
            'reset_code_expires_at' => now()->addMinutes(config('auth.code_timeout')),
            'phone_code' => $authType === 'phone' ? $request->phone_code : null
        ];

        $newAuth = $this->user->authenticationVerifications()->updateOrCreate(
            $whereConditions,
            $updateData
        );

        $authService->sendOtpChangeAuth($newAuth, $request, $otp, 'update_' . $authType);

        return json(__('OTP sent successfully'));
    }

    public function updateAuth(UpdateAuthRequest $request): JsonResponse
    {
        $authType = $request->auth_type; // 'email' or 'phone'
        $authValue = $request->auth; // the email or phone value

        // First, verify the code exists and is correct
        $verification = $this->user->authenticationVerifications()
            ->where('auth_type', $authType)
            ->where('auth', $authValue)
            ->first();

        // Update user's email or phone
        $this->user->update([
            $authType => $authValue,
            'phone_code' => $authType === 'phone' ? $request->phone_code : $this->user->phone_code
        ]);

        // Delete the verification record after successful update
        $verification->delete();

        return json(ShowProfileResource::make($this->user->refresh()), __('Auth was updated successfully'));
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $this->user->update($request->validated());

        return json(ShowProfileResource::make($this->user->refresh()));
    }

    public function updateLocale(string $locale): JsonResponse
    {
        $this->user->update([
            'locale' => $locale
        ]);

        return json(ShowProfileResource::make($this->user->refresh()));
    }

    public function switchNotification(): JsonResponse
    {
        $this->user->update([
            'is_notify' => !$this->user->is_notify
        ]);
        return json(ShowProfileResource::make($this->user->refresh()));
    }

    public function delete(): JsonResponse
    {
        // $this->user->delete();
        auth('api')->logout($this->user);
        return json(__('User was deleted successfully'));
    }

}
