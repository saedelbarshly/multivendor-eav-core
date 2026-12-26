<?php

namespace App\States\Return\Contracts;

use App\Models\User;
use App\Models\ReturnOrder;
use App\Enums\UserType;
use App\States\Return\Contracts\IReturnState;

abstract class ReturnState implements IReturnState
{
    protected ReturnOrder $returnOrder;

    public function __construct(ReturnOrder $returnOrder)
    {
        $this->returnOrder = $returnOrder;
    }

    protected function client()
    {
        $this->returnOrder->loadMissing('client');
        return $this->returnOrder->client;
    }

    protected function vendor()
    {
        $this->returnOrder->loadMissing('vendor');
        return $this->returnOrder->vendor;
    }

    public function handle(): ReturnOrder
    {
        return $this->returnOrder;
    }

    public function canApprove(): bool
    {
        return false;
    }
    public function canReject(): bool
    {
        return false;
    }

    public function canPick(): bool
    {
        return false;
    }

    public function canDeliver(): bool
    {
        return false;
    }
}
