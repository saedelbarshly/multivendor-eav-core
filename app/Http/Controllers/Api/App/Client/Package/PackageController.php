<?php

namespace App\Http\Controllers\Api\App\Client\Package;

use App\Models\Package;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Services\General\SubscriptionService;
use App\Http\Requests\Api\App\Package\SubscribeRequest;
use App\Http\Resources\Api\App\Package\PackageResource;
use App\Http\Resources\Api\App\Package\SubscriptionResource;

class PackageController extends Controller
{
    public function show()
    {
        $userId = auth('api')->check() ? auth('api')->id() : null;

        return $this->getPackageResponse(
            $userId,
            __('Packages retrieved successfully')
        );
    }


    private function getPackageResponse($userId, $message)
    {
        $packageQuery = Package::query();

        if ($userId) {
            $packageQuery->whereHas(
                'subscriptions',
                fn($q) =>
                $q->where('user_id', $userId)
            )->with([
                'subscriptions' => fn($q) =>
                $q->where('user_id', $userId)
            ]);
        }

        $package = $packageQuery->first() ?? Package::active()->first();

        if (!$package) {
            return json(null, __('Package will be available soon'));
        }

        $subscription = $userId
            ? $package->subscriptions()->where('user_id', $userId)->where('status', SubscriptionStatus::ACTIVE)->first()
            : null;

        $data = PackageResource::make($package)->resolve();

        $data['is_subscribed'] = (bool) $subscription;
        $data['subscription'] = $subscription
            ? new SubscriptionResource($subscription)
            : null;

        return json($data, $message);
    }



    public function subscribe(SubscribeRequest $request, SubscriptionService $subscriptions)
    {
        try {
            $validated = $request->validated();
            $package = Package::active()->findOrFail($validated['package_id']);
            $user = auth('api')->user();

            $result = $subscriptions->subscribe($user, $package, $package->price, PaymentMethod::from($validated['payment_method']));

            if (!$result) {
                return json(null, __('Your subscription is already active.'));
            }

            if ($result->isFailed()) {
                return json(null, $result->reason, 'failed', 422);
            }

            return $this->getPackageResponse($user->id, __('You have successfully subscribed to the package.'));
        } catch (\Exception $e) {
            return json(null, $e->getMessage() ?: __('Something went wrong.'), 'failed', 422);
        }
    }
}
