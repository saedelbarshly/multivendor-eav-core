<?php

namespace App\Http\Controllers\Api\App\Driver\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\General\Auth\DocumentRequest;
use App\Http\Requests\Api\General\Auth\LoginRequest;
use App\Http\Requests\Api\General\Auth\LogoutRequest;
use App\Http\Requests\Api\General\Auth\RefreshTokenRequest;
use App\Http\Requests\Api\General\Auth\RegisterRequest;
use App\Services\App\DriverRegisterService;
use App\Services\General\AuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthenticationService $service,
        private readonly DriverRegisterService $driver_register
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        return $this->service->login($request);
    }

    public function credentials(RegisterRequest $request): JsonResponse
    {
        return $this->driver_register->credentials($request);
    }

    public function document(DocumentRequest $request): JsonResponse
    {
        return $this->driver_register->document($request);
    }

    public function verify(Request $request): JsonResponse
    {
        $request->validate(
            [
                'token' => 'required',
                'code' => 'required',
                'device_token' => 'required|string',
                'device_type'  => 'required|string|in:android,ios,huawei,web',
            ]
        );
        return $this->driver_register->verify($request);
    }

    public function resendOtp(Request $request): JsonResponse
    {
        $request->validate(
            [
                'token' => 'required',
            ]
        );
        return $this->driver_register->sendCode($request);
    }

    public function logout(LogoutRequest $request): JsonResponse
    {
        return $this->service->logout($request);
    }
    public function refreshToken(RefreshTokenRequest $request): JsonResponse
    {
        return $this->service->refreshToken($request);
    }
}
