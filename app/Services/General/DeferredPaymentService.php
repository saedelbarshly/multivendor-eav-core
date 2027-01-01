<?php

namespace App\Services\General;

use App\Events\CreditPaidEvent;
use App\Exceptions\PaymentException;
use App\Models\ClientCredit;
use App\Models\CreditTransaction;
use App\Models\DeferredInvoice;
use App\Models\OrderGroup;
use App\Models\Payment;
use App\Enums\ClientCreditStatus;
use App\Enums\DeferredInvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DeferredPaymentService
{
    public function __construct(private readonly PaymentService $payments) {}

    /**
     * Process deferred payment for an order
     * Creates credit transactions and updates used_credit and vat_amount
     *
     * @param int $userId
     * @param Collection $vendorOrders - Collection of VendorOrderData
     * @param OrderGroup $orderGroup
     * @return array
     * @throws \Exception
     */
    public function processDeferredPayment(int $userId, Collection $vendorOrders, OrderGroup $orderGroup): array
    {
        // Get user's accepted deferred invoice
        $deferredInvoice = DeferredInvoice::where('user_id', $userId)
            ->where('status', DeferredInvoiceStatus::ACCEPTED)
            ->first();

        if (!$deferredInvoice) {
            throw new \Exception(trans('No accepted deferred invoice found'));
        }

        $transactions = [];
        $totalDeferredAmount = 0;

        foreach ($vendorOrders as $vendorOrder) {
            // Get active credit for this vendor
            $credit = ClientCredit::where('deferred_invoice_id', $deferredInvoice->id)
                ->where('vendor_id', $vendorOrder->vendorId)
                ->where('is_active', 1)
                ->where('status', ClientCreditStatus::ACTIVE)
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhereDate('expires_at', '>=', now()->toDateString());
                })
                ->lockForUpdate() // Lock for update to prevent race conditions
                ->first();

            if (!$credit) {
                throw new \Exception(trans('No active credit found for vendor'));
            }

            // Calculate deferred amount (subtotal + vat - discount)
            $deferredAmount = round($vendorOrder->subTotal - $vendorOrder->discount + $vendorOrder->vat, 2);

            // Check available credit
            $availableCredit = $credit->credit_limit - $credit->used_credit;

            if ($availableCredit < $deferredAmount) {
                throw new \Exception(trans('Insufficient credit balance for vendor'));
            }

            // Create credit transaction
            $creditBefore = $credit->used_credit;
            $creditAfter = $creditBefore + $deferredAmount;

            $transaction = CreditTransaction::create([
                'client_credit_id' => $credit->id,
                'user_id' => $userId,
                'deferred_invoice_id' => $deferredInvoice->id,
                'transactionable_type' => OrderGroup::class,
                'transactionable_id' => $orderGroup->id,
                'amount' => $deferredAmount,
                'credit_before' => $creditBefore,
                'credit_after' => $creditAfter,
                'type' => 'debit', // Debit because we're using credit
                'status' => 'completed',
                'description' => trans('Order payment via deferred credit - Order #:number', ['number' => $orderGroup->number]),
                'reference' => 'ORD-' . $orderGroup->id . '-VENDOR-' . $vendorOrder->vendorId,
                'completed_at' => now(),
            ]);

            // Update client credit: add to used_credit and vat_amount
            $credit->used_credit += $deferredAmount;
            $credit->vat_amount += $vendorOrder->vat;
            $credit->save();

            $transactions[] = $transaction;
            $totalDeferredAmount += $deferredAmount;
        }

        return [
            'transactions' => $transactions,
            'total_deferred_amount' => $totalDeferredAmount,
            'deferred_invoice_id' => $deferredInvoice->id,
        ];
    }

    /**
     * Validate deferred payment availability before creating order
     *
     * @param int $userId
     * @param Collection $vendorOrders
     * @return bool
     * @throws \Exception
     */
    public function validateDeferredPaymentAvailability(int $userId, Collection $vendorOrders): bool
    {
        // Get user's accepted deferred invoice
        $deferredInvoice = DeferredInvoice::where('user_id', $userId)
            ->where('status', DeferredInvoiceStatus::ACCEPTED)
            ->first();

        if (!$deferredInvoice) {
            throw new \Exception(trans('No accepted deferred invoice found'));
        }

        foreach ($vendorOrders as $vendorOrder) {
            // Get active credit for this vendor
            $credit = ClientCredit::where('deferred_invoice_id', $deferredInvoice->id)
                ->where('vendor_id', $vendorOrder->vendorId)
                ->where('is_active', 1)
                ->where('status', ClientCreditStatus::ACTIVE)
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhereDate('expires_at', '>=', now()->toDateString());
                })
                ->first();

            if (!$credit) {
                throw new \Exception(trans('No active credit found for vendor'));
            }

            // Calculate deferred amount
            $deferredAmount = $vendorOrder->subTotal - $vendorOrder->discount + $vendorOrder->vat;

            // Check available credit
            $availableCredit = $credit->credit_limit - $credit->used_credit;

            if ($availableCredit < $deferredAmount) {
                throw new \Exception(trans('Insufficient credit balance for vendor'));
            }
        }

        return true;
    }

    /**
     * Take the amounts of a cancelled order off the credits
     *
     * @param int|null $vendorId Only the order of this vendor. Null for the whole group.
     */
    public function reverseDeferredPayment(OrderGroup $orderGroup, ?int $vendorId = null): void
    {
        DB::transaction(function () use ($orderGroup, $vendorId) {
            $transactions = CreditTransaction::owed()
                ->where('transactionable_type', OrderGroup::class)
                ->where('transactionable_id', $orderGroup->id)
                ->when($vendorId, fn ($query) => $query->whereRelation('clientCredit', 'vendor_id', $vendorId))
                ->get();

            foreach ($transactions as $transaction) {
                $this->reverse($transaction);
            }
        });
    }

    private function reverse(CreditTransaction $transaction): void
    {
        $credit = ClientCredit::lockForUpdate()->findOrFail($transaction->client_credit_id);
        $creditAfter = round($credit->used_credit - $transaction->amount, 2);

        $reversal = CreditTransaction::create([
            'client_credit_id' => $credit->id,
            'user_id' => $transaction->user_id,
            'deferred_invoice_id' => $transaction->deferred_invoice_id,
            'transactionable_type' => $transaction->transactionable_type,
            'transactionable_id' => $transaction->transactionable_id,
            'amount' => $transaction->amount,
            'credit_before' => $credit->used_credit,
            'credit_after' => $creditAfter,
            'type' => 'credit', // Credit because we're refunding
            'status' => 'completed',
            'description' => trans('Reversal of transaction #:id', ['id' => $transaction->id]),
            'reference' => 'REV-' . $transaction->reference,
            'completed_at' => now(),
        ]);

        $transaction->update(['reversed_by' => $reversal->id]);
        $credit->update([
            'used_credit' => $creditAfter,
            'vat_amount' => round($credit->vat_amount - ($transaction->order()?->vat ?? 0), 2),
        ]);
    }

    /**
     * Create the payment for the completed orders on a credit. It remembers
     * which orders it is for, so an order that is completed later is not mixed in.
     */
    public function createRepayment(ClientCredit $credit, PaymentMethod $method): Payment
    {
        return DB::transaction(function () use ($credit, $method) {
            $credit = ClientCredit::lockForUpdate()->findOrFail($credit->id);

            return $this->payments->create($credit, $method, [
                'deferred_invoice_id' => $credit->deferred_invoice_id,
                'metadata' => ['credit_transaction_ids' => $credit->repayableTransactions()->pluck('id')->all()],
            ]);
        });
    }

    /**
     * The client repaid some orders. Called by the credit when the payment is confirmed.
     *
     * @throws PaymentException If one of the orders was repaid by another payment
     */
    public function settle(ClientCredit $credit, Payment $payment): void
    {
        $credit = ClientCredit::lockForUpdate()->findOrFail($credit->id);
        $ids = $payment->metadata['credit_transaction_ids'] ?? [];
        $transactions = $credit->transactions()->owed()->whereKey($ids)->lockForUpdate()->get();

        if (!$ids || $transactions->count() !== count($ids)) {
            throw new PaymentException("Payment {$payment->id} is for orders that credit {$credit->id} no longer owes.");
        }

        CreditTransaction::whereKey($ids)->update(['payment_id' => $payment->id]);

        $usedCredit = round($credit->used_credit - $payment->total, 2);
        $vat = $transactions->sum(fn (CreditTransaction $transaction) => $transaction->order()?->vat ?? 0);
        $credit->update([
            'used_credit' => $usedCredit,
            'vat_amount' => round($credit->vat_amount - $vat, 2),
            // A credit that has not expired stays open for new orders
            ...($usedCredit <= 0 && $credit->isPastExpiry() ? ['status' => ClientCreditStatus::PAID, 'paid_at' => now()] : []),
        ]);

        $transactions->pluck('transactionable_id')->unique()->each($this->markOrderAsPaid(...));

        // Adds the money to the vendor's wallet
        event(new CreditPaidEvent($payment));
    }

    /**
     * An order is paid in full when every vendor in it is repaid. Its paid
     * amount stays the shipping, because the repayment is a payment of its own.
     */
    private function markOrderAsPaid(int $orderGroupId): void
    {
        $isOwed = CreditTransaction::owed()
            ->where('transactionable_type', OrderGroup::class)
            ->where('transactionable_id', $orderGroupId)
            ->exists();

        if (!$isOwed) {
            OrderGroup::find($orderGroupId)?->payment?->update(['payment_status' => PaymentStatus::PAID]);
        }
    }
}
