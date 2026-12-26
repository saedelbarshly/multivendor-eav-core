<?php

namespace App\States\Order\OrderGroup\Contracts;

use App\Models\OrderGroup;

interface IOrderGroupState
{
    public function handle(): OrderGroup;

    public function canCancel(): bool;
    public function canAccept(): bool;
    public function canProcessing(): bool;
    public function canInwarehouse(): bool;
    public function canInTheWay(): bool;
    public function canShipped(): bool;
    public function canDelivered(): bool;
    public function canReceived(): bool;
    public function canCompleted(): bool;
    public function canFailed(): bool;
}
