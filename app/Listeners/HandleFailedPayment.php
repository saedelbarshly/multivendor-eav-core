<?php

namespace App\Listeners;

use App\Models\OrderGroup;
use App\Enums\PaymentStatus;
use App\Events\PaymentFailed;

class HandleFailedPayment
{
    public function handle(PaymentFailed $event): void
    {
        $payment = $event->payment;

        $payment->update([
            'payment_status' => PaymentStatus::FAILED,
        ]);

        if ($payment->payable instanceof OrderGroup) {
            $payment->payable->failed('Payment processing failed');
        }
    }
}
