<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Profile;

use App\Context\Payment\PaymentFactory;
use App\Enums\BillingType;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Vendor\Profile\BankRequest;
use App\Http\Requests\Api\Dashboard\Vendor\Profile\ChooseBillingTypeRequest;
use App\Http\Requests\Api\Dashboard\Vendor\Profile\ChooseCategoriesRequest;
use App\Http\Requests\Api\Dashboard\Vendor\Profile\ChooseDeliveryTypeRequest;
use App\Http\Requests\Api\Dashboard\Vendor\Profile\LocationRequest;
use App\Http\Requests\Api\Dashboard\Vendor\Profile\SubscribeRequest;
use App\Http\Requests\Api\General\Profile\EditAuthRequest;
use App\Http\Requests\Api\General\Profile\UpdateAuthRequest;
use App\Http\Requests\Api\General\Profile\UpdatePasswordRequest;
use App\Http\Requests\Api\General\Profile\UpdateProfileRequest;
use App\Http\Resources\Api\General\LocationResource;
use App\Http\Resources\Api\General\ShowProfileResource;
use App\Http\Resources\Api\General\SimpleBankResource;
use App\Http\Resources\Api\General\SimpleCategoryResource;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Subscription;
use App\Models\User;
use App\Services\General\AuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    private ?User $user;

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
        $token = auth('api')->login($this->user);
        $user = $this->user->refresh();
        $user->token = $token;
        return json(ShowProfileResource::make($user), __('Auth was updated successfully'));
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $validated = $request->validated();

            // Fields that require admin approval
            $requiresApprovalFields = ['billing_type', 'commercial_register_number', 'email'];
            $hasFieldsRequiringApproval = collect($requiresApprovalFields)
                ->some(fn($field) => isset($validated[$field]));

            if ($hasFieldsRequiringApproval) {
                DB::rollBack();
                return json(
                    [],
                    __('Changes to billing type, commercial register number, and email require admin approval. Please submit a profile update request instead.'),
                    'fail',
                    422
                );
            }

            // Update user data (name, avatar, birthday)
            $userData = collect($validated)->only(['name', 'username', 'phone', 'avatar', 'birthday'])->filter()->toArray();
            if (!empty($userData)) {
                $this->user->update($userData);
            }

            // Update merchant data if merchant exists
            if ($this->user->merchant) {
                // Prepare merchant data (excluding fields that require approval)
                $merchantData = collect($validated)->only([
                    'stock_alert_threshold'
                ])->filter()->toArray();

                if (!empty($merchantData)) {
                    $this->user->merchant->update($merchantData);
                }

                // The merchant itself may have nothing to save, so link the files here
                foreach (['logo', 'banner'] as $file) {
                    if (!empty($validated[$file])) {
                        $this->user->merchant->syncMedia($validated[$file], $file);
                    }
                }

                // Update merchant translations
                $translations = collect($validated)->only(['ar', 'en'])->filter()->toArray();
                if (!empty($translations)) {
                    foreach ($translations as $locale => $translation) {
                        if (!empty($translation)) {
                            $this->user->merchant->translateOrNew($locale)->fill($translation);
                        }
                    }
                    $this->user->merchant->save();
                }
            }

            DB::commit();

            return json(ShowProfileResource::make($this->user->refresh()), trans('Your profile has been updated successfully.'));
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], __('Failed to update profile: ') . $e->getMessage(), 'fail', 400);
        }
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

    /**
     * Get vendor's bank accounts
     */
    public function getBanks(): JsonResponse
    {
        $banks = $this->user->banks()->orderByDesc('is_default')->orderByDesc('created_at')->get();

        return json([
            'banks' => SimpleBankResource::collection($banks),
        ], __('Banks retrieved successfully'));
    }

    /**
     * Store or update vendor's bank account
     */
    public function updateOrCreateBank(BankRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $validated = $request->validated();

            // Check if this is an update (user already has a bank)
            $existingBank = $this->user->banks()->exists();

            // Use updateOrCreate to handle both create and update
            $bank = $this->user->banks()->updateOrCreate(
                ['user_id' => $this->user->id], // Search criteria
                [
                    'bank_name' => $validated['bank_name'],
                    'iban' => $validated['iban'],
                    'account_holder_name' => $validated['account_holder_name'],
                    'verification_status' => 'pending', // Always reset to pending
                    'is_default' => $existingBank ? $this->user->banks()->first()->is_default : true, // Keep existing default status or set true for new
                ]
            );

            $message = $existingBank
                ? __('Bank account updated successfully')
                : __('Bank account created successfully');

            DB::commit();

            return json([
                'bank' => SimpleBankResource::make($bank),
            ], $message, 'success', $existingBank ? 200 : 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], __('Failed to save bank account: ') . $e->getMessage(), 'fail', 400);
        }
    }

    /**
     * Set a bank account as default
     */
    public function setDefaultBank($bankId): JsonResponse
    {
        $bank = $this->user->banks()->findOrFail($bankId);

        if (!$bank->isVerified()) {
            return json([], __('Only verified bank accounts can be set as default'), 'fail', 422);
        }

        $bank->setAsDefault();

        return json([
            'bank' => SimpleBankResource::make($bank->refresh()),
        ], __('Default bank account updated successfully'));
    }

    /**
     * Delete a bank account
     */
    public function deleteBank($bankId): JsonResponse
    {
        $bank = $this->user->banks()->findOrFail($bankId);

        if ($bank->is_default && $this->user->banks()->count() > 1) {
            return json([], __('Cannot delete default bank account. Please set another bank as default first.'), 'fail', 422);
        }

        $bank->delete();

        return json([], __('Bank account deleted successfully'));
    }

    /**
     * Get vendor's locations
     */
    public function getLocations(): JsonResponse
    {
        $locations = $this->user->locations()->orderByDesc('is_default')->orderByDesc('created_at')->get();

        return json([
            'locations' => LocationResource::collection($locations),
        ], __('Locations retrieved successfully'));
    }

    /**
     * Store or update vendor's location
     */
    public function updateOrCreateLocation(LocationRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $validated = $request->validated();

            // Check if location_id is provided for update
            $locationId = $request->input('location_id');

            if ($locationId) {
                // Update existing location
                $location = $this->user->locations()->findOrFail($locationId);
                $location->update($validated);
                $message = __('Location updated successfully');
                $statusCode = 200;
            } else {
                // Create new location
                // Automatically set as default if this is the first location
                $isFirstLocation = !$this->user->locations()->exists();
                $validated['is_default'] = $isFirstLocation;

                $location = $this->user->locations()->create($validated);
                $message = __('Location created successfully');
                $statusCode = 201;
            }

            DB::commit();

            return json([
                'location' => LocationResource::make($location),
            ], $message, 'success', $statusCode);
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], __('Failed to save location: ') . $e->getMessage(), 'fail', 400);
        }
    }

    /**
     * Set a location as default
     */
    public function setDefaultLocation($locationId): JsonResponse
    {
        $location = $this->user->locations()->findOrFail($locationId);

        // Unset all other defaults
        $this->user->locations()->update(['is_default' => false]);

        // Set this location as default
        $location->update(['is_default' => true]);

        return json([
            'location' => LocationResource::make($location->refresh()),
        ], __('Default location updated successfully'));
    }

    /**
     * Delete a location
     */
    public function deleteLocation($locationId): JsonResponse
    {
        $location = $this->user->locations()->findOrFail($locationId);

        if ($location->is_default && $this->user->locations()->count() > 1) {
            return json([], __('Cannot delete default location. Please set another location as default first.'), 'fail', 422);
        }

        $location->delete();

        return json([], __('Location deleted successfully'));
    }

    /**
     * Choose vendor categories (specialties)
     */
    public function chooseCategories(ChooseCategoriesRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $categoryIds = $request->validated()['category_ids'];

            // Sync categories to specialties table
            $this->user->specialties()->sync($categoryIds);

            DB::commit();

            return json([
                'categories' => SimpleCategoryResource::collection($this->user->specialties()->get()),
            ], __('Categories updated successfully'));
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], __('Failed to update categories: ') . $e->getMessage(), 'fail', 400);
        }
    }

    /**
     * Choose vendor billing type
     */
    public function chooseBillingType(ChooseBillingTypeRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $validated = $request->validated();
            $billingType = $validated['billing_type'];

            // Update or create merchant record
            if (!$this->user->merchant) {
                return json([], __('Merchant profile not found'), 'fail', 404);
            }

            // Check if merchant already has a billing type set
            if ($this->user->merchant->billing_type !== null) {
                DB::rollBack();
                return json(
                    [],
                    __('Billing type changes require admin approval. Please submit a profile update request instead.'),
                    'fail',
                    422
                );
            }

            $updateData = [
                'billing_type' => $billingType,
            ];

            // Add subscription-specific fields if billing type is subscription
            if ($billingType === BillingType::SUBSCRIPTION->value) {
                $updateData['stock_alert_threshold'] = $validated['stock_alert_threshold'] ?? null;
                $updateData['expiry_alert_before_days'] = $validated['expiry_alert_before_days'] ?? null;
            }

            $this->user->merchant->update($updateData);

            DB::commit();

            $responseData = [
                'billing_type' => $this->user->merchant->billing_type,
            ];

            // Include subscription fields in response if applicable
            if ($billingType === BillingType::SUBSCRIPTION->value) {
                $responseData['stock_alert_threshold'] = $this->user->merchant->stock_alert_threshold;
                $responseData['expiry_alert_before_days'] = $this->user->merchant->expiry_alert_before_days;
            }

            return json($responseData, __('Billing type updated successfully'));
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], __('Failed to update billing type: ') . $e->getMessage(), 'fail', 400);
        }
    }

    /**
     * Choose vendor delivery type
     */
    public function chooseDeliveryType(ChooseDeliveryTypeRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $validated = $request->validated();
            $deliveryType = $validated['delivery_type'];

            // Update or create merchant record
            if (!$this->user->merchant) {
                return json([], __('Merchant profile not found'), 'fail', 404);
            }

            $this->user->merchant->update([
                'delivery_type' => $deliveryType,
            ]);

            // If delivery type is MERCHANT, handle delivery cities
            if ($deliveryType === 'merchant' && isset($validated['delivery_cities'])) {
                // Delete existing delivery cities
                $this->user->merchant->deliveryCities()->delete();

                // Create new delivery cities
                foreach ($validated['delivery_cities'] as $cityData) {
                    $this->user->merchant->deliveryCities()->create([
                        'user_id' => $this->user->id,
                        'country_id' => $cityData['country_id'],
                        'city_id' => $cityData['city_id'],
                        'delivery_price' => $cityData['delivery_price'],
                    ]);
                }
            } elseif ($deliveryType === 'platform') {
                // If switching to platform delivery, remove all delivery cities
                $this->user->merchant->deliveryCities()->delete();
            }

            DB::commit();

            // Load delivery cities for response
            $response = [
                'delivery_type' => $this->user->merchant->delivery_type,
            ];

            if ($deliveryType === 'merchant') {
                $response['delivery_cities'] = $this->user->merchant->deliveryCities()
                    ->with(['country', 'city'])
                    ->get();
            }

            return json($response, __('Delivery type updated successfully'));
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], __('Failed to update delivery type: ') . $e->getMessage(), 'fail', 400);
        }
    }


    public function subscribe(SubscribeRequest $request)
    {
        DB::beginTransaction();
        try {
            $validated = $request->validated();
            $user = auth('api')->user();

            // Get package if provided, otherwise use setting
            $package = isset($validated['package_id']) && $validated['package_id'] ? Package::find($validated['package_id']) : null;
            $subscriptionAmount = $package ? $package->price : setting('merchant_monthly_subscription_fee');

            $subscription = Subscription::where('user_id', $user->id)->first();

            if ($subscription && $subscription->status == SubscriptionStatus::ACTIVE && $subscription->end_at->isFuture()) {
                return json(null, __('Your subscription is already active.'));
            } else {
                // New or expired subscription - handle both first time and renewal
                if ($subscription) {
                    // Renewal
                    $subscription->update([
                        'package_id' => $package?->id,
                        'start_at'   => now(),
                        'end_at'     => now()->addDays(30),
                        'status'     => SubscriptionStatus::PENDING,
                        'amount'     => $subscriptionAmount,
                    ]);
                    $subscription->increment('renewal_count');
                } else {
                    // First time subscription
                    $subscription = Subscription::create([
                        'user_id'    => $user->id,
                        'package_id' => $package?->id,
                        'start_at'   => now(),
                        'end_at'     => now()->addDays(30),
                        'status'     => SubscriptionStatus::PENDING,
                        'amount'     => $subscriptionAmount,
                    ]);
                }
            }

            $payment = Payment::create([
                'user_id'        => $user->id,
                'payable_id'     => $subscription->id,
                'payable_type'   => Subscription::class,
                'payment_method' => $validated['payment_method'],
                'payment_status' => PaymentStatus::PAID,
                'total'          => $subscriptionAmount,
                'paid_amount'    => $subscriptionAmount,
            ]);

            $paymentContext = PaymentFactory::make($validated['payment_method']);
            $paymentSuccess = $paymentContext->pay($payment);

            if (!$paymentSuccess) {
                throw new \Exception(__('Payment processing failed. Please try again.'));
            }

            DB::commit();

            $message = $subscription->renewal_count > 0
                ? __('Your subscription has been renewed successfully.')
                : __('You have successfully subscribed to the package.');

            return json(ShowProfileResource::make($user->refresh()), $message);
        } catch (\Exception $e) {
            DB::rollBack();
            return json(null, $e->getMessage() ?: __('Something went wrong.'), 'failed', 422);
        }
    }
}
