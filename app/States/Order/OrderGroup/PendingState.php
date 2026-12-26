<?php

namespace App\States\Order\OrderGroup;

use App\States\Order\OrderGroup\Contracts\OrderGroupState;
use Override;

class PendingState extends OrderGroupState
{
    public function canCancel(): bool
    {
        return true;
    }

    public function canProcessing(): bool
    {
        return true;
    }
    #[Override]
    public function canAccept():bool
    {
        return true;
    }
}
