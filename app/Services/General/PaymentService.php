<?php

namespace App\Services\General;

use App\Context\Payment\PaymentFactory;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\WalletTransactionType;
use App\Exceptions\PaymentException;
use App\Models\Payment;
use App\Strategy\Payment\Payable;
use App\Strategy\Payment\PaymentResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Create the payment in the same transaction as the model it pays for, and
 * start it after that transaction ends. A failed payment then stays in the
 * table, and a gateway is never called while the database is locked.
 */
class PaymentService
{
    /**
     * @param array $details Other columns of the payment, such as the price breakdown
     */
    public function create(Payable&Model $payable, PaymentMethod $method, array $details = []): Payment
    {
        return Payment::create([
            ...$details,
            'payable_type'   => $payable->getMorphClass(),
            'payable_id'     => $payable->getKey(),
            'user_id'        => $payable->payer()->id,
            'payment_method' => $method,
            'payment_status' => PaymentStatus::NOT_PAID,
            'total'          => $payable->payableAmount(),
            'paid_amount'    => 0,
        ]);
    }

    public function start(Payment $payment): PaymentResult
    {
        try {
            $result = PaymentFactory::make($payment->payment_method)->start($payment);

            if ($result->isPaid()) {
                $this->confirm($payment);
            }
        } catch (\Throwable $e) {
            Log::error('Payment failed', ['payment_id' => $payment->id, 'exception' => $e]);
            $result = PaymentResult::failed(trans('Payment processing failed. Please try again.'));
        }

        if ($result->isFailed()) {
            $this->fail($payment, $result->reason);
        }

        return $result;
    }

    /**
     * Mark the payment as paid and tell its payable. A payment with a part
     * that is due later becomes partially paid.
     *
     * @return bool False if it was already paid, and then nothing runs again
     * @throws PaymentException If the payment failed before
     */
    public function confirm(Payment $payment): bool
    {
        $confirmed = DB::transaction(function () use ($payment) {
            $locked = $this->lock($payment);

            if ($locked->payment_status === PaymentStatus::FAILED) {
                throw new PaymentException("Payment {$locked->id} has failed and cannot be confirmed.");
            }

            if ($locked->payment_status !== PaymentStatus::NOT_PAID) {
                return false;
            }

            $payable = $this->payableOf($locked);

            PaymentFactory::make($locked->payment_method)->collect($locked);
            $paid = $locked->amountDue();
            $locked->update([
                'payment_status' => $paid < (float) $locked->total ? PaymentStatus::PARTIALLY_PAID : PaymentStatus::PAID,
                'paid_amount'    => $paid,
            ]);
            $payable->onPaid($locked);

            return true;
        });

        $payment->refresh();

        return $confirmed;
    }

    /**
     * @return bool False if the payment was already paid or failed
     */
    public function fail(Payment $payment, string $reason): bool
    {
        $failed = DB::transaction(function () use ($payment, $reason) {
            $locked = $this->lock($payment);

            if ($locked->payment_status !== PaymentStatus::NOT_PAID) {
                return false;
            }

            $locked->update([
                'payment_status' => PaymentStatus::FAILED,
                'metadata'       => [...($locked->metadata ?? []), 'failure_reason' => $reason],
            ]);
            $this->payableOf($locked)->onPaymentFailed($locked, $reason);

            return true;
        });

        $payment->refresh();

        return $failed;
    }

    /**
     * Give money back to the payer's wallet, up to what was paid and not
     * refunded yet.
     *
     * @param Model $for What the refund is for. The wallet shows it next to the amount.
     * @return float The amount that was given back
     */
    public function refund(Payment $payment, float $amount, Model $for): float
    {
        $refunded = DB::transaction(function () use ($payment, $amount, $for) {
            $locked = $this->lock($payment);
            $refunded = round(min($amount, $locked->paid_amount - $locked->refund_amount), 2);

            if ($refunded <= 0) {
                return 0.0;
            }

            WalletService::make($locked->user)->deposit(
                amount: $refunded,
                type: WalletTransactionType::REFUND,
                modelable: $for,
            );
            $locked->update(['refund_amount' => $locked->refund_amount + $refunded]);

            return $refunded;
        });

        $payment->refresh();

        return $refunded;
    }

    private function lock(Payment $payment): Payment
    {
        return Payment::query()->lockForUpdate()->findOrFail($payment->id);
    }

    private function payableOf(Payment $payment): Payable
    {
        return $payment->payable instanceof Payable
            ? $payment->payable
            : throw new PaymentException("Payment {$payment->id} belongs to {$payment->payable_type}, which is not payable.");
    }
}
