<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\User;

use App\Enums\UserType;
use App\Filter\UserFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Admin\Vendor\UpdateVendorProfileRequest;
use App\Http\Requests\Api\General\User\UserRequest;
use App\Http\Resources\Api\General\ListUserResource;
use App\Http\Resources\Api\General\ShowProfileResource;
use App\Http\Resources\Api\General\SimpleUserResource;
use App\Models\User;
use App\Services\General\MerchantService;
use App\Services\General\UserService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\JsonResponse;

class VendorController extends Controller
{
    public function __construct(
        private readonly UserService $userService,
        private readonly MerchantService $merchantService
    ) {}

    public function index(UserFilter $userFilter): JsonResponse
    {
        $vendors = $this->userService->list($userFilter, UserType::VENDOR);

        ListUserResource::wrap('vendors');

        return json(
            ListUserResource::collection($vendors)
                ->response()
                ->getData(true),
            trans('Vendors retrieved successfully')
        );
    }

    public function all(UserFilter $userFilter): JsonResponse
    {
        $vendors = $this->userService->listAll($userFilter, UserType::VENDOR);

        return json(
            SimpleUserResource::collection($vendors),
            trans('Vendors retrieved successfully')
        );
    }

    public function show($id): JsonResponse
    {
        $vendor = $this->userService->show($id, UserType::VENDOR, ['merchant.categories', 'merchant.deliveryCities.city', 'locations', 'specialties']);

        return json(ShowProfileResource::make($vendor), trans('Vendor retrieved successfully'));
    }

    public function store(UserRequest $request): JsonResponse
    {
        $vendor = $this->userService->create($request->validated() + ['user_type' => UserType::VENDOR]);

        return json(ShowProfileResource::make($vendor->load('merchant')), trans('Vendor created successfully. Credentials sent to email.'));
    }

    public function update(UserRequest $request, User $vendor): JsonResponse
    {
        // Check if trying to update categories without permission
        if ($request->has('category_ids') && $vendor->merchant) {
            if (!$this->merchantService->canUpdateCategories($vendor->merchant)) {
                return json([], trans('Vendor cannot change main categories'), 'error', 403);
            }
        }

        $vendor = $this->userService->update($vendor, $request->validated());

        return json(ShowProfileResource::make($vendor->load('merchant')), trans('Vendor updated successfully'));
    }

    public function destroy(User $vendor): JsonResponse
    {
        // Check if vendor has any orders
        if ($vendor->vendorOrders()->exists()) {
            return json([], trans('Cannot delete vendor with orders'), 'error', 422);
        }

        // Check if vendor has any wallet transactions
        if ($vendor->wallet && $vendor->wallet->transactions()->exists()) {
            return json([], trans('Cannot delete vendor with transactions'), 'error', 422);
        }

        $this->userService->delete($vendor);
        return json([], 'Vendor deleted successfully');
    }

    public function toggle(User $vendor, string $field): JsonResponse
    {
        $vendor = $this->userService->toggle($vendor, $field);
        return json(ShowProfileResource::make($vendor), trans('Vendor status updated successfully'));
    }

    public function statistics(User $vendor): JsonResponse
    {
        $vendor = $this->userService->vendorStatistics($vendor);
        return json($vendor, trans('Vendor statistics retrieved successfully'));
    }


    /**
     * Update vendor profile (flexible update - only updates sent fields)
     * Handles: logo, commercial_register, stock_alert, translations, location, categories
     */
    public function updateProfile(UpdateVendorProfileRequest $request, User $vendor): JsonResponse
    {
        try {
            DB::beginTransaction();

            if (!$vendor->merchant) {
                return json([], trans('Vendor merchant data not found'), 'error', 404);
            }

            $validated = $request->validated();
            $merchant = $vendor->merchant;

            // Update merchant fields only if sent
            $merchantData = [];

            if (isset($validated['commercial_register_number'])) {
                $merchantData['commercial_register_number'] = $validated['commercial_register_number'];
            }

            if (isset($validated['stock_alert_threshold'])) {
                $merchantData['stock_alert_threshold'] = $validated['stock_alert_threshold'];
            }

            if (isset($validated['expiry_alert_before_days'])) {
                $merchantData['expiry_alert_before_days'] = $validated['expiry_alert_before_days'];
            }

            if (isset($validated['iban'])) {
                $merchantData['iban'] = $validated['iban'];
            }

            if (isset($validated['delivery_type'])) {
                $merchantData['delivery_type'] = $validated['delivery_type'];
            }

            // Update merchant basic fields
            if (!empty($merchantData)) {
                $merchant->update($merchantData);
            }

            // Handle media files (logo, commercial_register_file)
            if (isset($validated['logo'])) {
                $merchant->syncMedia([$validated['logo']], 'logo');
            }

            if (isset($validated['commercial_register_file'])) {
                $merchant->syncMedia([$validated['commercial_register_file']], 'commercial_register_file');
            }

            // Handle translations (only if sent)
            foreach (['ar', 'en'] as $locale) {
                if (isset($validated[$locale]) && !empty($validated[$locale])) {
                    $translation = $merchant->translateOrNew($locale);

                    if (isset($validated[$locale]['name'])) {
                        $translation->name = $validated[$locale]['name'];
                    }

                    if (isset($validated[$locale]['description'])) {
                        $translation->description = $validated[$locale]['description'];
                    }

                    $translation->save();
                }
            }

            // Handle delivery cities (only if sent)
            if (isset($validated['delivery_cities'])) {
                $this->merchantService->syncDeliveryCities($vendor, $validated['delivery_cities']);
            }

            // Handle location (only if sent)
            if (isset($validated['location']) && !empty($validated['location'])) {
                $locationData = [
                    'city_id' => $validated['location']['city_id'],
                ];

                if (isset($validated['location']['lat'])) {
                    $locationData['lat'] = $validated['location']['lat'];
                }

                if (isset($validated['location']['lng'])) {
                    $locationData['lng'] = $validated['location']['lng'];
                }

                if (isset($validated['location']['name'])) {
                    $locationData['name'] = $validated['location']['name'];
                }

                if (isset($validated['location']['property_number'])) {
                    $locationData['property_number'] = $validated['location']['property_number'];
                }

                if (isset($validated['location']['details'])) {
                    $locationData['details'] = $validated['location']['details'];
                }

                if (isset($validated['location']['url'])) {
                    $locationData['url'] = $validated['location']['url'];
                }

                $vendor->locations()->updateOrCreate(
                    ['user_id' => $vendor->id],
                    $locationData
                );
            }

            // Handle categories (only if sent)
            if (isset($validated['category_ids'])) {
                // Check if vendor can change categories
                if (!$this->merchantService->canUpdateCategories($merchant)) {
                    DB::rollBack();
                    return json([], trans('Vendor cannot change main categories'), 'error', 403);
                }

                $merchant->categories()->sync($validated['category_ids']);
                $vendor->specialties()->sync($validated['category_ids']);
            }

            DB::commit();

            return json(
                ShowProfileResource::make($vendor->fresh()->load([
                    'merchant.translations',
                    'merchant.categories',
                    'merchant.deliveryCities.city',
                    'locations',
                    'specialties'
                ])),
                trans('Vendor profile updated successfully')
            );
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], trans('Failed to update vendor profile: ') . $e->getMessage(), 'error', 400);
        }
    }
}
