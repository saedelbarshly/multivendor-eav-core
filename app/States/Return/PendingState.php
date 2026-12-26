<?php

namespace App\States\Return;

use App\States\Return\Contracts\ReturnState;

class PendingState extends ReturnState
{
    public function canApprove(): bool { return true; }
    public function canReject(): bool { return true; }
}
