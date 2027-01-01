<?php

namespace App\Strategy\Payment;

use App\Enums\WalletTransactionType;
use App\Models\Payment;
use App\Services\General\WalletService;

class WalletPayment implements IPaymentStrategy
{
    public function start(Payment $payment): PaymentResult
    {
        $available = WalletService::make($payment->user)->getAvailableBalance();

        return $available >= $payment->amountDue()
            ? PaymentResult::paid()
            : PaymentResult::failed(trans('Insufficient wallet balance.'));
    }

    public function collect(Payment $payment): void
    {
        WalletService::make($payment->user)->withdrawal(
            amount: $payment->amountDue(),
            type: WalletTransactionType::WITHDRAWAL,
            modelable: $payment,
        );
    }
}
