<?php

namespace App\Strategy\Payment;

use App\Models\User;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;


class CodPayment implements IPaymentStrategy
{
    public function preCheckPayment(IPayable $payable): bool
    {
        // COD is always available (no pre-check needed)
        return true;
    }

    public function processPayment(IPayable $payable): void
    {
        DB::transaction(function () use ($payable) {
            $total = $payable->getPayableAmount();
            // $cashFeePercentage = (float) (setting('cash_fees') ?? 0);
            // $cashFees = ($total * $cashFeePercentage / 100);
            // $totalWithFees = $total + $cashFees;

            // Update the order with cash fees if applicable
            // if ($payable instanceof Order && $cashFees > 0) {
            //     $payable->update([
            //         'total' => $totalWithFees,
            //         'cash_fees' => $cashFees,
            //     ]);
            // }

            $payable->onPaymentSuccess();
        });
    }
}
