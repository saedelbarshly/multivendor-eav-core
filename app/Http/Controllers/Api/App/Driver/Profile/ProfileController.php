<?php

namespace App\Http\Controllers\Api\App\Driver\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\App\Location\LocationRequest;
use App\Http\Requests\Api\Dashboard\Vendor\Profile\BankRequest;
use App\Http\Requests\Api\General\Profile\EditAuthRequest;
use App\Http\Requests\Api\General\Profile\UpdateAuthRequest;
use App\Http\Requests\Api\General\Profile\UpdatePasswordRequest;
use App\Http\Requests\Api\General\Profile\UpdateDocumentRequest;
use App\Http\Requests\Api\General\Profile\UpdateProfileRequest;
use App\Http\Resources\Api\General\LocationResource;
use App\Http\Resources\Api\General\ShowProfileResource;
use App\Http\Resources\Api\General\SimpleBankResource;
use App\Models\User;
use App\Services\General\AuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    public function delete(): JsonResponse
    {
        // $this->user->delete();
        auth('api')->logout();
        return json(__('User was deleted successfully'));
    }

    /**
     * Update driver's documents
     */
    public function updateDocument(UpdateDocumentRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $validated = $request->validated();

            // Get or create driver record for the user
            $driver = $this->user->driver()->firstOrCreate(
                ['user_id' => $this->user->id],
                []
            );
            $driver->update($validated);
            DB::commit();

            return json([
                'driver' => $driver->fresh(),
            ], __('Documents updated successfully'), 'success', 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], __('Failed to update documents: ') . $e->getMessage(), 'fail', 400);
        }
    }


    /**
     * Store or update driver's location (only one location per driver)
     */
    public function updateOrCreateLocation(LocationRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $validated = $request->validated();

            // Use updateOrCreate to ensure only one location per user
            $location = $this->user->locations()->updateOrCreate(
                ['user_id' => $this->user->id], // Search criteria - find by user_id
                array_merge($validated, [
                    'is_default' => true // Always set as default since there's only one
                ])
            );

            $message = $location->wasRecentlyCreated
                ? __('Location created successfully')
                : __('Location updated successfully');

            DB::commit();

            return json([
                'location' => LocationResource::make($location),
            ], $message, 'success', $location->wasRecentlyCreated ? 201 : 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], __('Failed to save location: ') . $e->getMessage(), 'fail', 400);
        }
    }

    /**
     * Store or update driver's bank account (only one bank per driver)
     */
    public function updateOrCreateBank(BankRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $validated = $request->validated();

            // Use updateOrCreate to ensure only one bank account per user
            $bank = $this->user->banks()->updateOrCreate(
                ['user_id' => $this->user->id], // Search criteria - find by user_id
                [
                    'bank_name' => $validated['bank_name'],
                    'iban' => $validated['iban'],
                    'account_holder_name' => $validated['account_holder_name'],
                    'verification_status' => 'pending', // Always reset to pending on update
                    'is_default' => true, // Always set as default since there's only one
                ]
            );

            $message = $bank->wasRecentlyCreated
                ? __('Bank account created successfully')
                : __('Bank account updated successfully');

            DB::commit();

            return json([
                'bank' => SimpleBankResource::make($bank),
            ], $message, 'success', $bank->wasRecentlyCreated ? 201 : 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], __('Failed to save bank account: ') . $e->getMessage(), 'fail', 400);
        }
    }


}
