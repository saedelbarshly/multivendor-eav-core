<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\User;

use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Filter\UserFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Admin\User\DriverStatusRequest;
use App\Http\Requests\Api\General\User\UserRequest;
use App\Http\Resources\Api\General\ListUserResource;
use App\Http\Resources\Api\General\ShowProfileResource;
use App\Models\User;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\Services\General\UserService;
use Symfony\Component\HttpFoundation\JsonResponse;

class DriverController extends Controller
{
    public function __construct(
        private readonly UserService $userService
    ) {}

    public function index(UserFilter $userFilter): JsonResponse
    {
        $drivers = $this->userService->list($userFilter, UserType::DRIVER);

        ListUserResource::wrap('drivers');

        if ($drivers instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            return json(
                ListUserResource::collection($drivers)
                    ->response()
                    ->getData(true),
                trans('Drivers retrieved successfully')
            );
        }

        return json(ListUserResource::collection($drivers), trans('Drivers retrieved successfully'));
    }

    public function show($id): JsonResponse
    {
        $driver = $this->userService->show($id, UserType::DRIVER, ['wallet']);

        return json(ShowProfileResource::make($driver), trans('Driver retrieved successfully'));
    }

    public function store(UserRequest $request): JsonResponse
    {
        $driver = $this->userService->create($request->validated() + ['user_type' => UserType::DRIVER->value]);

        return json(ShowProfileResource::make($driver), trans('Driver created successfully'));
    }

    public function update(UserRequest $request, User $driver): JsonResponse
    {
        $driver = $this->userService->update($driver, $request->validated());
        return json(ShowProfileResource::make($driver), trans('Driver updated successfully'));
    }

    public function destroy(User $driver): JsonResponse
    {
        // Check if driver has any orders
        if ($driver->driverOrders()->exists()) {
            return json([], trans('Cannot delete driver with orders'),'error', 422);
        }

        // Check if driver has any wallet transactions
        if ($driver->wallet && $driver->wallet->transactions()->exists()) {
            return json([], trans('Cannot delete driver with transactions'),'error', 422);
        }

        $this->userService->delete($driver);
        return json([], 'Driver deleted successfully');
    }

    public function toggle(User $driver, string $field): JsonResponse
    {
        $driver = $this->userService->toggle($driver, $field);
        return json(ShowProfileResource::make($driver), trans('Driver status updated successfully'));
    }

    /**
     * Accept a driver registration
     */
    public function accept(DriverStatusRequest $request, User $driver): JsonResponse
    {
        if ($driver->user_type !== UserType::DRIVER) {
            return json([], trans('User is not a driver'), 'error', 422);
        }

        if ($driver->status === UserStatus::ACCEPTED) {
            return json([], trans('Driver is already accepted'), 'error', 422);
        }

        // Update status to accepted
        $driver->update([
            'status' => UserStatus::ACCEPTED,
            'is_active' => true,
        ]);
        // TODO: Send notification to driver
        notifySafely($driver, new GeneralNotification(NotificationMessages::AcceptDriver()));

        return json(
            ShowProfileResource::make($driver->fresh()),
            trans('Driver accepted successfully')
        );
    }

    /**
     * Reject a driver registration
     */
    public function reject(DriverStatusRequest $request, User $driver): JsonResponse
    {
        // Verify the user is a driver
        if ($driver->user_type !== UserType::DRIVER) {
            return json([], trans('User is not a driver'), 'error', 422);
        }

        // Check if already rejected
        if ($driver->status === UserStatus::REJECTED) {
            return json([], trans('Driver is already rejected'), 'error', 422);
        }

        // Update status to rejected
        $driver->update([
            'status' => UserStatus::REJECTED,
            'is_active' => false,
        ]);
        // TODO: Send notification to driver with reason
        notifySafely($driver, new GeneralNotification(NotificationMessages::RejectDriver()));
        return json(
            ShowProfileResource::make($driver->fresh()),
            trans('Driver rejected successfully')
        );
    }
    
    public function statistics(User $driver): JsonResponse
    {
        $driver = $this->userService->driverStatistics($driver);
        return json($driver, trans('Driver statistics retrieved successfully'));
    }
}
