<?php

namespace App\Context\Payment;

use App\Enums\PaymentMethod;
use App\Strategy\Payment\CodPayment;
use App\Strategy\Payment\IPaymentStrategy;
use App\Strategy\Payment\OnlinePayment;
use App\Strategy\Payment\WalletPayment;

class PaymentFactory
{
    public static function make(PaymentMethod $method): IPaymentStrategy
    {
        return match ($method) {
            PaymentMethod::WALLET => new WalletPayment,
            PaymentMethod::COD    => new CodPayment,
            // A deferred order pays its shipping online
            PaymentMethod::ONLINE, PaymentMethod::DEFERRED => new OnlinePayment,
        };
    }
}
