<?php

namespace App\Strategy\Payment;

use App\Models\Payment;

interface IPaymentStrategy
{
    /**
     * Ask for the money. Runs outside a database transaction, so it can call
     * a payment gateway.
     */
    public function start(Payment $payment): PaymentResult;

    /**
     * Take the money when it is kept in our own database. Runs in the same
     * transaction that marks the payment as paid.
     */
    public function collect(Payment $payment): void;
}
