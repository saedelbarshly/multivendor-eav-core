<?php

namespace App\States\Order\OrderGroup;

use App\Enums\OrderStatus;
use App\Enums\WalletTransactionType;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Notifications\GeneralNotification;
use App\Services\General\DriverCashService;
use App\Services\General\NotificationMessages;
use App\Services\General\WalletService;
use App\States\Order\OrderGroup\Contracts\OrderGroupState;

class CompletedState extends OrderGroupState
{
    public function handle(): OrderGroup
    {
        $client = $this->client();
        $this->orderGroup->orders()
            ->whereNot('status', OrderStatus::CANCELLED)
            ->each(function (Order $order) {
                $order->complete();
            });

        // A pickup order has no driver: the client pays the vendor
        $driver = $this->driver();
        app(DriverCashService::class)->collect($this->orderGroup, $driver);

        if ($driver) {
            WalletService::make($driver)->deposit(
                amount: $this->orderGroup->payment->shipping_cost,
                type: WalletTransactionType::DEPOSIT,
                status: 'completed',
                reference: null,
                modelable: $this->orderGroup
            );
        }

        notifySafely($client, new GeneralNotification(NotificationMessages::clientOrderStatus($this->orderGroup)));

        return $this->orderGroup;
    }
}
