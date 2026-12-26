<?php

namespace App\States\Order\SubOrder;

use App\Enums\DeliveryMethod;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\States\Order\SubOrder\Contracts\OrderState;

class DeliveredState extends OrderState
{
    public function canCompleted(): bool { return true; }

    public function handle(): Order
    {
        $driver = $this->driver();
        
        notifySafely($driver, new GeneralNotification(NotificationMessages::driverOrderDelivered($this->order)));

        $orderGroup = $this->order->orderGroup;
        
        if ($orderGroup && $orderGroup->delivery_method === DeliveryMethod::RECEIVE) {
            // Check if all sub-orders are now delivered
            $allDelivered = $orderGroup->orders()
                ->where('id', '!=', $this->order->id) // Exclude current order
                ->where('status', '!=', OrderStatus::DELIVERED->value)
                ->where('status', '!=', OrderStatus::COMPLETED->value)
                ->where('status', '!=', OrderStatus::CANCELLED->value)
                ->where('status', '!=', OrderStatus::FAILED->value)
                ->doesntExist();
            
            if ($allDelivered) {
                // This is the last sub-order to be delivered, complete the OrderGroup
                $orderGroup->completed();
            }
        }

        return $this->order;
    }
}
