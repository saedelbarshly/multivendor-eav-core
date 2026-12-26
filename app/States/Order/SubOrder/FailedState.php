<?php

namespace App\States\Order\SubOrder;

use App\Models\Order;
use App\States\Order\SubOrder\Contracts\OrderState;

class FailedState extends OrderState
{
    public function handle(): Order
    {
        $this->returnStock();

        return $this->order;
    }
}
