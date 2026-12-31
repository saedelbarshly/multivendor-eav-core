<?php

namespace App\Strategy\Payment;

use App\Models\Payment;
use App\Models\User;

/**
 * A model that can be paid for. PaymentService does the rest: it needs no
 * change for a new payable model.
 */
interface Payable
{
    public function payableAmount(): float;

    public function payer(): User;

    /**
     * Runs once, in the same transaction that marks the payment as paid. An
     * exception here cancels the whole payment.
     */
    public function onPaid(Payment $payment): void;

    /** Gives back whatever was reserved for this payment */
    public function onPaymentFailed(Payment $payment, string $reason): void;
}
