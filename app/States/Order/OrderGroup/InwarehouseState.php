<?php

namespace App\States\Order\OrderGroup;

use App\Models\OrderGroup;
use App\Services\General\NotificationMessages;
use App\Notifications\GeneralNotification;
use App\States\Order\OrderGroup\Contracts\OrderGroupState;

class InwarehouseState extends OrderGroupState
{
    public function canCancel(): bool
    {
        return true;
    }

    public function canInTheWay(): bool
    {
        return true;
    }

    public function canShipped(): bool
    {
        return true;
    }

    public function handle(): OrderGroup
    {
        $client         = $this->client();
        notifySafely($client, new GeneralNotification(NotificationMessages::clientOrderStatus($this->orderGroup)));
        return $this->orderGroup;
    }
}
