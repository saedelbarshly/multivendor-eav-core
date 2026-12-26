<?php

namespace App\States\Return;

use App\Models\ReturnOrder;
use App\Notifications\GeneralNotification;
use App\States\Return\Contracts\ReturnState;
use App\Services\General\NotificationMessages;

class RejectedState extends ReturnState
{
    public function handle(): ReturnOrder
    {
        $client       = $this->client();
        notifySafely(supervisors(), notification: new GeneralNotification(NotificationMessages::adminReturnOrder($this->returnOrder)));
        notifySafely($client, new GeneralNotification(NotificationMessages::clientReturnOrder($this->returnOrder)));
        return $this->returnOrder;
    }

}