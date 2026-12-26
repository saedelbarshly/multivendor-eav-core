<?php

namespace App\States\Order\OrderGroup;

use App\Models\OrderGroup;
use App\Services\General\NotificationMessages;
use App\Notifications\GeneralNotification;
use App\States\Order\OrderGroup\Contracts\OrderGroupState;

class AcceptedState extends OrderGroupState
{
    public function canProcessing(): bool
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
