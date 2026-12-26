<?php

namespace App\Services\General;

use App\Models\ClientCredit;
use App\Models\CreditTransaction;
use App\Models\DeferredInvoice;
use App\Models\OrderGroup;
use App\Enums\ClientCreditStatus;
use App\Enums\DeferredInvoiceStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DeferredPaymentService
{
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
                ->where('status', ClientCreditStatus::PENDING)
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
            $deferredAmount = $vendorOrder->subTotal - $vendorOrder->discount + $vendorOrder->vat;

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
     * Reverse deferred payment transactions (for order cancellation/refund)
     *
     * @param OrderGroup $orderGroup
     * @return void
     */
    public function reverseDeferredPayment(OrderGroup $orderGroup): void
    {
        // Get all credit transactions for this order
        $transactions = CreditTransaction::where('transactionable_type', OrderGroup::class)
            ->where('transactionable_id', $orderGroup->id)
            ->where('status', 'completed')
            ->whereNull('reversed_by')
            ->get();

        foreach ($transactions as $transaction) {
            DB::transaction(function () use ($transaction) {
                $credit = $transaction->clientCredit;

                // Create reversal transaction
                $reversalTransaction = CreditTransaction::create([
                    'client_credit_id' => $credit->id,
                    'user_id' => $transaction->user_id,
                    'deferred_invoice_id' => $transaction->deferred_invoice_id,
                    'transactionable_type' => $transaction->transactionable_type,
                    'transactionable_id' => $transaction->transactionable_id,
                    'amount' => $transaction->amount,
                    'credit_before' => $credit->used_credit,
                    'credit_after' => $credit->used_credit - $transaction->amount,
                    'type' => 'credit', // Credit because we're refunding
                    'status' => 'completed',
                    'description' => trans('Reversal of transaction #:id', ['id' => $transaction->id]),
                    'reference' => 'REV-' . $transaction->reference,
                    'completed_at' => now(),
                ]);

                // Mark original transaction as reversed
                $transaction->reversed_by = $reversalTransaction->id;
                $transaction->save();

                // Update client credit: subtract from used_credit and vat_amount
                $vatAmount = $transaction->amount * (setting('vat') / (100 + setting('vat')));
                $credit->used_credit -= $transaction->amount;
                $credit->vat_amount -= $vatAmount;
                $credit->save();
            });
        }
    }
}
