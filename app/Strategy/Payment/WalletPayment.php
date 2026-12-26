<?php

namespace App\Strategy\Payment;

use App\Enums\WalletTransactionType;
use App\Strategy\Payment\IPayable;
use Illuminate\Support\Facades\DB;
use App\Services\General\WalletService;

class WalletPayment implements IPaymentStrategy
{
    public function preCheckPayment(IPayable $payable): bool
    {
        $balance = $payable->getUser()->wallet->balance;
        return $balance >= $payable->getPayableAmount();
    }


    public function processPayment(IPayable $payable): void
    {
        $user = $payable->getUser();
        $amount = $payable->getPayableAmount();

        DB::transaction(function () use ($user, $amount, $payable) {
            $walletService = new WalletService($user);
            $walletService->withdrawal(
                amount: $amount,
                type: WalletTransactionType::WITHDRAWAL,
                status: 'completed',
                reference: null,
                modelable: $payable instanceof \Illuminate\Database\Eloquent\Model ? $payable : null
            );

            $payable->onPaymentSuccess();
        });
    }
}
