<?php
namespace App\Services\Dashboard\Report;

use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\Wallet;
use App\Models\Product;


class NavbarService
{
    public function vendorNavbar(?int $vendorId)
    {
        $wallet = Wallet::where('user_id', $vendorId)->first();

        return [
            'total_orders'   => Order::where('vendor_id', $vendorId)->count(),
            'total_products' => Product::where('user_id', $vendorId)->count(),
            'wallet_balance' => round($wallet->balance ?? 0, 2),
            'hold_balance'   => round($wallet->hold_balance ?? 0, 2),
        ];
    }

    public function driverNavbar(?int $driverId)
    {
        $wallet = Wallet::where('user_id', $driverId)->first();

        // Count total deliveries assigned to this driver
        $totalDeliveries = OrderGroup::where('driver_id', $driverId)->count();

        // Count completed deliveries
        $completedDeliveries = OrderGroup::where('driver_id', $driverId)
            ->whereIn('status', ['delivered', 'completed'])
            ->count();

        return [
            'total_deliveries'     => $totalDeliveries,
            'completed_deliveries' => $completedDeliveries,
            'wallet_balance'       => round($wallet->balance ?? 0, 2),
            'hold_balance'         => round($wallet->hold_balance ?? 0, 2),
        ];
    }
}   