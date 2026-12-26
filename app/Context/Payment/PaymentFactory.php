<?php

namespace App\Context\Payment;

use App\Enums\PaymentMethod;
use App\Strategy\Payment\CodPayment;
use App\Strategy\Payment\IPaymentStrategy;
use App\Strategy\Payment\OnlinePayment;
use App\Strategy\Payment\WalletPayment;
use App\Context\Payment\PaymentContext;



class PaymentFactory
{
    public static function make(string $method): PaymentContext
    {
        $strategies = [
            PaymentMethod::WALLET->value => WalletPayment::class,
            PaymentMethod::COD->value   => CodPayment::class,
            PaymentMethod::ONLINE->value   => OnlinePayment::class,
            PaymentMethod::DEFERRED->value => OnlinePayment::class, // Deferred uses online payment for shipping
        ];

        if (!isset($strategies[$method])) {
            throw new \InvalidArgumentException("Payment method [$method] is not supported.");
        }

        $strategyClass = $strategies[$method];

        /** @var IPaymentStrategy $strategy */
        $strategy = new $strategyClass();

        return new PaymentContext($strategy);
    }
}
