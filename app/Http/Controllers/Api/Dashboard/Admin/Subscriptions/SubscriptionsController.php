<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Subscriptions;

use App\Models\Payment;
use App\Models\Subscription;
use App\Enums\SubscriptionStatus;
use Illuminate\Http\JsonResponse;
use App\Filter\SubscriptionFilter;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Dashboard\Admin\Package\SubscriptionResource;
use App\Http\Resources\Api\Dashboard\Admin\Payment\PaymentResource;

class SubscriptionsController extends Controller
{
    public function index(SubscriptionFilter $filter): JsonResponse
    {
        $stats = Subscription::selectRaw('
            COUNT(*) as total_subscriptions,
            COUNT(DISTINCT user_id) as unique_users,
            SUM(CASE WHEN status = ? AND end_at > NOW() THEN 1 ELSE 0 END) as active_subscriptions
        ', [SubscriptionStatus::ACTIVE->value])
            ->first();

        $paymentStats = Payment::where('payable_type', Subscription::class)
            ->selectRaw('SUM(total) as total_profit')
            ->first();

        $totalRenewals = Subscription::sum('renewal_count');

        $subscriptions = Subscription::filter($filter)
            ->orderByDesc('updated_at')
            ->loadRelations()
            ->paginate(15);

        SubscriptionResource::wrap('subscriptions');
        $resource = SubscriptionResource::collection($subscriptions)->additional([
            'profit'                 => intval($paymentStats->total_profit ?? 0),
            'total_renewals'         => intval($totalRenewals),
            'unique_users'           => intval($stats->unique_users ?? 0),
            'total_subscriptions'    => intval($stats->total_subscriptions ?? 0),
            'active_subscriptions'   => intval($stats->active_subscriptions ?? 0),
            'inactive_subscriptions' => intval(($stats->total_subscriptions ?? 0) - ($stats->active_subscriptions ?? 0)),
        ]);

        return json(
            $resource->response()->getData(true),
            trans('Retrieved successfully')
        );
    }

    public function activeSubscriptions(): JsonResponse
    {
        $subscriptions = Subscription::active()
            ->with(['user', 'package', 'payments'])
            ->latest()
            ->paginate(15);

        SubscriptionResource::wrap('subscriptions');
        return json(
            SubscriptionResource::collection($subscriptions)->response()->getData(true),
            trans('Retrieved successfully')
        );
    }

    public function subscriptionPayments($subscriptionId): JsonResponse
    {
        $subscription = Subscription::with(['user', 'package'])
            ->findOrFail($subscriptionId);

        $payments = $subscription->payments()
            ->with('user')
            ->orderByDesc('created_at')
            ->paginate(15);

        // Calculate payment statistics
        $paymentStats = $subscription->payments()
            ->selectRaw('
                COUNT(*) as total_count,
                SUM(paid_amount) as total_paid,
                SUM(CASE WHEN payment_status = ? THEN paid_amount ELSE 0 END) as successful_payments,
                SUM(CASE WHEN payment_status = ? THEN 1 ELSE 0 END) as failed_count
            ', [\App\Enums\PaymentStatus::PAID->value, \App\Enums\PaymentStatus::FAILED->value])
            ->first();

        PaymentResource::wrap('payments');
        $resource = PaymentResource::collection($payments)->additional([
            'subscription' => SubscriptionResource::make($subscription),
            'statistics' => [
                'total_payments' => intval($paymentStats->total_count ?? 0),
                'total_paid' => round(floatval($paymentStats->total_paid ?? 0), 2),
                'successful_payments' => round(floatval($paymentStats->successful_payments ?? 0), 2),
                'failed_payments_count' => intval($paymentStats->failed_count ?? 0),
                'renewal_count' => intval($subscription->renewal_count ?? 0),
            ],
        ]);

        return json(
            $resource->response()->getData(true),
            trans('Retrieved successfully')
        );
    }
}
