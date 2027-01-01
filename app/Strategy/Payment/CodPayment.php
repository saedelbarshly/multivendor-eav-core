<?php

namespace App\Strategy\Payment;

use App\Models\Payment;

class CodPayment implements IPaymentStrategy
{
    public function start(Payment $payment): PaymentResult
    {
        // DriverCashService confirms it when the order is closed
        return PaymentResult::waiting();
    }

    public function collect(Payment $payment): void
    {
        // The cash is outside the system
    }
}
