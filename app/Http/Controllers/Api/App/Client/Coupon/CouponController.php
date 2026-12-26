<?php

namespace App\Http\Controllers\Api\App\Client\Coupon;

use App\Models\User;
use App\Models\Coupon;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\App\Coupon\CouponResource;

class CouponController extends Controller
{

    public function index()
    {
        $user = User::find(auth('api')->id());
        $hasActiveSubscription = $user->subscription()->active()->exists();
        
        // Check if user has any orders
        $hasCompletedOrder = $user->clientOrders()->exists();

        $coupons = Coupon::query()
            ->with(['applicable'])
            ->active()
            // Hide first-order coupons if user already has orders
            ->when($hasCompletedOrder, function ($query) {
                $query->where('is_first_order', false);
            })
            ->orderBy('end_at', 'asc')
            ->paginate(request('per_page', 10));

        return CouponResource::collection($coupons)
            ->additional([
                'status'  => 'success',
                'message' => __('Coupons retrieved successfully'),
            ]);
    }
}
