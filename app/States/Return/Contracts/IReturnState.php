<?php

namespace App\States\Return\Contracts;

use App\Models\ReturnOrder;

interface IReturnState
{
    public function handle(): ReturnOrder;

    public function canApprove(): bool;
    public function canReject(): bool;
    public function canPick(): bool;
    public function canDeliver(): bool;
}
