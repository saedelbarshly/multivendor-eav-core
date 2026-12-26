<?php

namespace App\Http\Middleware;

use App\Enums\BillingType;
use App\Enums\SubscriptionStatus;
use App\Enums\UserType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('api')->user();

        // Check if user is authenticated and is a vendor
        if (!auth('api')->check() || $user->user_type !== UserType::VENDOR) {
            return json(null, trans('You are not authorized to make this action'), 'fail', 403);
        }

        // Check if vendor has a merchant profile
        if (!$user->merchant) {
            return json(null, trans('Merchant profile not found'), 'fail', 404);
        }

        // Check if billing type is subscription
        if ($user->merchant->billing_type === BillingType::SUBSCRIPTION) {
            // Check if vendor has an active subscription
            $subscription = $user->subscription;
            
            $hasActiveSubscription = $subscription 
                && $subscription->status === SubscriptionStatus::ACTIVE
                && $subscription->end_at > now();

            if (!$hasActiveSubscription) {
                return json(null, trans('You need an active subscription to perform this action'), 'fail', 403);
            }
        }

        return $next($request);
    }
}
