<?php
namespace App\Strategy\Payment;

use App\Models\User;

interface IPayable
{
    public function getPayableAmount(): float;
    public function onPaymentSuccess(): void;
    public function onPaymentFailure(string $reason): void;
    public function getUser(): User;
}
