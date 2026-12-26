<?php

namespace App\States\Order\SubOrder;

use App\Models\Order;
use App\States\Order\SubOrder\Contracts\OrderState;

class PendingState extends OrderState
{
    public function canCancel(): bool { return true; }
    public function canProcessing(): bool { return true; }
}
