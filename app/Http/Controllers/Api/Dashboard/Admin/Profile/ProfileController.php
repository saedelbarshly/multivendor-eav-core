<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Profile;

use App\Models\Permission;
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

        $otp = generateOtp(4);

        $verification = $this->user->authenticationVerifications()->updateOrCreate([
            'user_id' => $this->user->id
        ], [
            'auth_type' => $authType,
            'auth' => $request->auth,
            'reset_code' => $otp,
            'reset_code_expires_at' => now()->addMinutes(config('auth.code_timeout')),
            'phone_code' => $authType === 'phone' ? $request->phone_code : null
        ]);

        $authService->sendOtpChangeAuth($verification, $request, $otp, 'update_' . $authType);

        return json(__('OTP sent successfully'));
    }

    public function updateAuth(UpdateAuthRequest $request): JsonResponse
    {
        $this->user->update([
            $request->auth_type => $request->auth,
            'phone_code' => $request->auth_type == 'phone' ? $request->phone_code : $this->user->phone_code
        ]);

        $this->user->authenticationVerifications()
            ->where('auth_type', $request->auth_type)
            ->where('auth', $request->auth)
            ->delete();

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


    public function getMyPermissions()
    {
        $user = auth('api')->user();
        if ($user->is_super) {
            $permissions = Permission::pluck('back_route_name');
        } else {
            $permissions  =  $user->role ? $user->role?->permissions()->pluck('back_route_name') : [];
        }
        $groupedPermissions = $user->getPermissions($permissions);
        return json($groupedPermissions, status: 'success', headerStatus: 200);
    }
}
