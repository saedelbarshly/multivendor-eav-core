<?php

namespace App\Services\App;

use App\Enums\RegistrationState;
use App\Enums\UserType;
use App\Http\Requests\Api\General\Auth\DocumentRequest;
use App\Http\Requests\Api\General\Auth\RegisterRequest;
use App\Jobs\HandleRegistrationStepJob;
use App\Pipelines\DriverCredentialPipe;
use App\Pipelines\DriverDocumentPipe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Validation\ValidationException;

class DriverRegisterService
{

    public function credentials(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        try {
            $token = generateVerificationToken();
            $credentials  = [
                'name'       => $data['name'],
                'phone'      => $data['phone'],
                'phone_code' => $data['phone_code'],
                'email'      => $data['email'],
                'password'   => $data['password'],
                'user_type'  => UserType::DRIVER->value,
                'avatar'     => $data['avatar'],
                'locale'     => $request->header('Accept-Language'),
            ];

            Bus::dispatchAfterResponse(new HandleRegistrationStepJob(
                step: RegistrationState::CREDENTIALS->value,
                meta: [
                    'token'      => $token,
                    'credentials'    => $credentials,
                ]
            ));

            return json([
                'step' => RegistrationState::DOCUMENT->value,
                'token' => $token,
            ], message: __('Registration step sent successfully'));
        } catch (\Throwable $e) {
            log_activity('error', [
                'step' => RegistrationState::CREDENTIALS->value,
                'error' => $e->getMessage(),
            ]);
            return json(message: $e->getMessage(), status: 'fail', headerStatus: ($e instanceof (ValidationException::class)) ? 422 : 500);
        }
    }

    public function document(DocumentRequest $request): JsonResponse
    {
        $data = $request->validated();
        try {
              Bus::dispatchAfterResponse(new HandleRegistrationStepJob(
                step: RegistrationState::DOCUMENT->value,
                meta: [
                    'token'                => $data['token'],
                    'document'             => true,
                    'documents'            => [
                        'national_id'          => $data['national_id'],
                        'license'              => $data['license'],
                        'vehicle_registration' => $data['vehicle_registration'],
                        'plate_number'         => $data['plate_number'],
                        'vehicle_image'        => $data['vehicle_image'],
                        'iban'                 => $data['iban'] ?? null,
                    ]
                ]
                ));
            $this->sendCode($request);
            return json([
                'step' => RegistrationState::VERIFY->value,
                'token' => $data['token']
            ], message: __('Document paper sent successfully'));
        } catch (\Throwable $e) {
            log_activity('error', [
                'step' => RegistrationState::DOCUMENT->value,
                'error' => $e->getMessage(),
            ]);
            return json(message: $e->getMessage(), status: 'fail', headerStatus: ($e instanceof (ValidationException::class)) ? 422 : 500);
        }
    }

    public function sendCode(Request $request): JsonResponse
    {
        try {
              Bus::dispatchAfterResponse(new HandleRegistrationStepJob(
                step: RegistrationState::CODE_SENT->value,
                meta: [
                    'token'      => $request->token,
                    'code_sent'  => true,
                    'code'       => generateOtp(4),
                    'expires_at' => now()->addMinutes(5),
                ]
                 ));
            return json([
                'step' => RegistrationState::VERIFY->value,
                'token' => $request->token
            ], message: __('Code sent successfully'));
        } catch (\Throwable $e) {
            log_activity('error', [
                'step' => RegistrationState::CODE_SENT->value,
                'error' => $e->getMessage(),
            ]);
            return json(message: $e->getMessage(), status: 'fail', headerStatus: ($e instanceof (ValidationException::class)) ? 422 : 500);
        }
    }

    public function verify(Request $request): JsonResponse
    {
        try {
            $token = $request->token;
            $key   = "reg:step:$token";
            $data = json_decode(Redis::get($key), true);
            
            if (!$data) {
                return json(message: 'Invalid or expired token', status: 'fail', headerStatus: 422);
            }
            
            if (!isset($data['code']) || !isset($data['expires_at'])) {
                return json(message: 'Verification code not found. Please request a new code.', status: 'fail', headerStatus: 422);
            }
            
            if ($data['code'] == $request->code && now()->isBefore($data['expires_at'])) {
                $data['is_verified'] = true;
                $data['device_token'] = $request->device_token;
                $data['device_type']  =  $request->device_type;
                $data['agent_token']  = request()->header('Agent-Token');
                Redis::setex($key, 300, json_encode($data));

                  Bus::dispatchAfterResponse(new HandleRegistrationStepJob(
                    step: RegistrationState::COMPLETE->value,
                    meta: [
                        'token'    => $request->token,
                        'complete' => true,
                    ]
                 ));

                dispatch(function () use ($token) {
                    $this->complete($token);
                })->afterResponse();

                return json([
                    'step' => RegistrationState::COMPLETE->value,
                    'token' => $token
                ], trans('Phone verified successfully'), 'success', 200);
            } else {
                return json(message: 'Invalid code', status: 'fail', headerStatus: 422);
            }
        } catch (\Throwable $e) {
            log_activity('error', [
                'step' => RegistrationState::VERIFY->value,
                'error' => $e->getMessage(),
            ]);
            return json(message: $e->getMessage(), status: 'fail', headerStatus: ($e instanceof (ValidationException::class)) ? 422 : 500);
        }
    }


    public function complete(string $token): JsonResponse
    {
        DB::beginTransaction();
        try {            
            $result = app(Pipeline::class)
                ->send($token)
                ->through([
                    DriverCredentialPipe::class,
                    DriverDocumentPipe::class,
                ])
                ->thenReturn();
                            
            DB::commit();
            return json(null, trans('Administration will review your registration and will get mail 💬'), 'success', 200);
        } catch (\Throwable $e) {
            DB::rollBack();
            return json(message: $e->getMessage(), status: 'fail', headerStatus: ($e instanceof (ValidationException::class)) ? 422 : 500);
        }
    }
}
