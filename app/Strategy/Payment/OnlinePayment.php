<?php

namespace App\Strategy\Payment;

use App\Models\Payment;

/** A simulation that accepts every payment until a gateway is added */
class OnlinePayment implements IPaymentStrategy
{
    public function start(Payment $payment): PaymentResult
    {
        return PaymentResult::paid();
    }

    public function collect(Payment $payment): void
    {
        // The gateway holds the money
    }
}
