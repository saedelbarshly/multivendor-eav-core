<?php

namespace App\States\Order\SubOrder\Contracts;

use App\Models\Order;

interface IOrderState
{
    public function handle(): Order;

    public function canCancel(): bool;
    public function canProcessing(): bool;
    public function canDelivered(): bool;
    public function canCompleted(): bool;
    public function canFailed(): bool;
}
