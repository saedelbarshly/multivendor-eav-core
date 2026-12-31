<?php

namespace App\Listeners;

use App\Enums\WalletTransactionType;
use App\Events\CreditPaidEvent;
use App\Models\CreditTransaction;
use App\Models\Payment;
use App\Models\WalletTransaction;
use App\Services\General\WalletService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AddVendorWalletOnCreditPaid implements ShouldQueue
{
    public int $tries = 5;

    /** Seconds to wait before each new try */
    public array $backoff = [10, 60, 300, 900];

    /**
     * Give the vendor the payout of the repaid orders, the same amount that a
     * normal order gives when it is completed.
     */
    public function handle(CreditPaidEvent $event): void
    {
        DB::transaction(function () use ($event) {
            // Locked so two runs of this job cannot both add the money
            $payment = Payment::query()->lockForUpdate()->findOrFail($event->payment->id);

            if ($this->isAlreadyAdded($payment)) {
                return;
            }

            $payout = CreditTransaction::where('payment_id', $payment->id)->get()
                ->sum(fn (CreditTransaction $transaction) => $transaction->order()?->vendor_payout ?? 0);

            if ($payout <= 0) {
                Log::warning('Credit paid but no amount to add to vendor wallet', ['payment_id' => $payment->id]);

                return;
            }

            WalletService::make($payment->payable->vendor)->deposit(
                amount: round($payout, 2),
                type: WalletTransactionType::CREDIT_PAYMENT,
                modelable: $payment,
                note: "Payment received for client credit #{$payment->payable_id}",
            );
        });
    }

    /**
     * Runs after the last try. The client has paid by then, so the vendor's
     * money has to be added by hand or by retrying the failed job.
     */
    public function failed(CreditPaidEvent $event, \Throwable $exception): void
    {
        Log::error('Failed to add amount to vendor wallet after credit payment', [
            'payment_id' => $event->payment->id,
            'error' => $exception->getMessage(),
        ]);
    }

    private function isAlreadyAdded(Payment $payment): bool
    {
        return WalletTransaction::query()
            ->where('type', WalletTransactionType::CREDIT_PAYMENT)
            ->where('modelable_type', Payment::class)
            ->where('modelable_id', $payment->id)
            ->exists();
    }
}
