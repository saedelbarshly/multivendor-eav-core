<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A client repaid completed orders of one vendor */
class CreditPaidEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(public Payment $payment) {}
}
