<?php

namespace App\Http\Controllers\Api\App\Client\Package;

use App\Models\Package;
use App\Models\Payment;
use App\Enums\PaymentStatus;
use App\Models\Subscription;
use App\Enums\SubscriptionStatus;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Context\Payment\PaymentContext;
use App\Context\Payment\PaymentFactory;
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



    public function subscribe(SubscribeRequest $request)
    {
        DB::beginTransaction();
        try {
            $validated = $request->validated();
            $package = Package::active()->findOrFail($validated['package_id']);
            $user = auth('api')->user();

            $subscription = Subscription::where('user_id', $user->id)->first();

            if ($subscription && $subscription->status == SubscriptionStatus::ACTIVE && $subscription->end_at->isFuture()) {
                return json(null, __('Your subscription is already active.'));
            } else {
                // New or expired subscription
                // New or expired subscription
                if ($subscription) {
                    $subscription->update([
                        'package_id' => $package->id,
                        'start_at'   => now(),
                        'end_at'     => now()->addDays(30),
                        'status'     => SubscriptionStatus::PENDING,
                    ]);
                    $subscription->increment('renewal_count');
                } else {
                    $subscription = Subscription::create([
                        'user_id'    => $user->id,
                        'package_id' => $package->id,
                        'start_at'   => now(),
                        'end_at'     => now()->addDays(30),
                        'status'     => SubscriptionStatus::PENDING,
                    ]);
                }
            }
            $payment = Payment::create([
                'user_id'        => $user->id,
                'payable_id'     => $subscription->id,
                'payable_type'   => Subscription::class,
                'payment_method' => $validated['payment_method'],
                'payment_status' => PaymentStatus::PAID,
                'total'          => $package->price,
                'paid_amount'    => $package->price,
            ]);

            $paymentContext = PaymentFactory::make($validated['payment_method']);
            $paymentSuccess = $paymentContext->pay($payment);


            if (!$paymentSuccess) {
                throw new \Exception('Payment processing failed. Please try again.');
            }

            DB::commit();
            return $this->getPackageResponse($user->id, __('You have successfully subscribed to the package.'));
        } catch (\Exception $e) {
            DB::rollBack();
            return json(null, $e->getMessage() ?: __('Something went wrong.'), 'failed', 422);
        }
    }
}
