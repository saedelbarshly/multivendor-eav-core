<?php

namespace App\States\Order\OrderGroup;

use App\Models\Order;
use App\Enums\OrderStatus;
use App\Models\OrderGroup;
use App\Notifications\GeneralNotification;
use App\Services\General\DriverCashService;
use App\Services\General\NotificationMessages;
use App\States\Order\OrderGroup\Contracts\OrderGroupState;

class ReceivedState extends OrderGroupState
{
    public function handle(): OrderGroup
    {
        $client         = $this->client();

        // An admin closed the order, so the company has the cash
        app(DriverCashService::class)->collect($this->orderGroup, null);

        $this->orderGroup->orders()
            ->whereNot('status', OrderStatus::CANCELLED)
            ->each(function (Order $order) {
                $order->complete();
            });

        notifySafely($client, new GeneralNotification(NotificationMessages::clientOrderStatus($this->orderGroup)));
        return $this->orderGroup;
    }
}
