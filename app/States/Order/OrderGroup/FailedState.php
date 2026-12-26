<?php

namespace App\States\Order\OrderGroup;

use App\Models\Order;
use App\Enums\OrderStatus;
use App\Models\OrderGroup;
use App\States\Order\OrderGroup\Contracts\OrderGroupState;

class FailedState extends OrderGroupState
{
    public function handle(): OrderGroup
    {
        $this->orderGroup->orders()
            ->with(['items.variant', 'items.product'])
            ->whereNot('status', OrderStatus::FAILED)
            ->each(function (Order $order) {
                $order->failed('Failed Payment');
            });
        return $this->orderGroup;
    }
}
