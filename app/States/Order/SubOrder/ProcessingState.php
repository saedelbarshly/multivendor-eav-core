<?php

namespace App\States\Order\SubOrder;

use App\Enums\DeliveryMethod;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\States\Order\SubOrder\Contracts\OrderState;

class ProcessingState extends OrderState
{
    public function canDelivered(): bool { return true; }
    public function canCompleted(): bool { return true; }
    public function canCancel(): bool { return true; }

    public function handle(): Order
    {
        $driver = $this->driver();
        
        // Notify driver that order is being processed
        notifySafely($driver, new GeneralNotification(NotificationMessages::driverProcessSubOrder($this->order)));
        
        // If delivery method is RECEIVE, update OrderGroup to Processing (only once)
        $orderGroup = $this->order->orderGroup;
        if ($orderGroup && 
            $orderGroup->delivery_method === DeliveryMethod::RECEIVE &&
            $orderGroup->status !== OrderStatus::PROCESSING) {
            $orderGroup->process();
        }

        
        
        return $this->order;
    }
}