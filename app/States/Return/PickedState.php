<?php

namespace App\States\Return;

use App\Models\ReturnOrder;
use App\Notifications\GeneralNotification;
use App\States\Return\Contracts\ReturnState;
use App\Services\General\NotificationMessages;

class PickedState extends ReturnState
{
    public function canDeliver(): bool { return true; }
    public function handle(): ReturnOrder
    {
        // $supervisors  = $this->supervisors();
        $client       = $this->client();
        // notifySafely($supervisors, notification: new GeneralNotification(NotificationMessages::adminReturnOrder($this->returnOrder)));
        notifySafely($client, notification: new GeneralNotification(NotificationMessages::clientReturnOrder($this->returnOrder)));
        return $this->returnOrder;
    }

}