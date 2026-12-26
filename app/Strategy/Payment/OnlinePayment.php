<?php

namespace App\Strategy\Payment;

class OnlinePayment implements IPaymentStrategy
{
    public function preCheckPayment(IPayable $payable): bool
    {
        return true; // Always ready for simulation
    }

    public function processPayment(IPayable $payable): void
    {
        $paymentSuccess = true;

        if ($paymentSuccess) {
            $payable->onPaymentSuccess();
        } else {
            throw new \Exception('Simulated card failure');
        }
    }
}
