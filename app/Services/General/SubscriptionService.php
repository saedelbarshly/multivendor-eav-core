<?php

namespace App\Services\General;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\Package;
use App\Models\Subscription;
use App\Models\User;
use App\Strategy\Payment\PaymentResult;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    public function __construct(private readonly PaymentService $payments) {}

    /**
     * Pay for a new subscription or renew the old one. Its dates and status
     * change only when the payment is confirmed.
     *
     * @return PaymentResult|null Null if the user already has an active subscription
     */
    public function subscribe(User $user, ?Package $package, float $amount, PaymentMethod $method): ?PaymentResult
    {
        $payment = DB::transaction(function () use ($user, $package, $amount, $method) {
            // Two requests at the same moment must not create two subscriptions
            User::query()->lockForUpdate()->findOrFail($user->id);

            $subscription = Subscription::firstOrNew(
                ['user_id' => $user->id],
                ['status' => SubscriptionStatus::PENDING],
            );
            if ($subscription->isActive()) {
                return null;
            }

            $subscription->fill(['package_id' => $package?->id, 'amount' => $amount])->save();

            return $this->payments->create($subscription, $method);
        });

        if (!$payment) {
            return null;
        }

        $result = $this->payments->start($payment);

        // It also fails when another request was paid first
        return $result->isFailed() && $user->subscription()->active()->exists() ? null : $result;
    }
}
