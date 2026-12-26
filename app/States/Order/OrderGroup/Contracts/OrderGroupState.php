<?php

namespace App\States\Order\OrderGroup\Contracts;

use App\Models\OrderGroup;
use App\States\Order\OrderGroup\Contracts\IOrderGroupState;

abstract class OrderGroupState implements IOrderGroupState
{
    protected OrderGroup $orderGroup;

    public function __construct(OrderGroup $orderGroup)
    {
        $this->orderGroup = $orderGroup;
    }
    protected function client()
    {
        return $this->orderGroup->client;
    }
    protected function driver()
    {
        return $this->orderGroup->driver;
    }
    protected function payment()
    {
        return $this->orderGroup->payment;
    }

    public function handle(): OrderGroup
    {
        return $this->orderGroup;
    }

    public function canProcessing(): bool
    {
        return false;
    }
    public function canCancel(): bool
    {
        return false;
    }
    public function canInwarehouse(): bool
    {
        return false;
    }
    public function canShipped(): bool
    {
        return false;
    }
    public function canDelivered(): bool
    {
        return false;
    }
    public function canReceived(): bool
    {
        return false;
    }

    public function canCompleted(): bool
    {
        return false;
    }

    public function canFailed(): bool
    {
        return true;
    }

    public function canAccept(): bool
    {
        return false;
    }

    public function canInTheWay(): bool
    {
        return false;
    }
}
