<?php

namespace App\Strategy\Payment;

interface IPaymentStrategy
{
    public function preCheckPayment(IPayable $payable): bool;
    public function processPayment(IPayable $payable): void;
}
