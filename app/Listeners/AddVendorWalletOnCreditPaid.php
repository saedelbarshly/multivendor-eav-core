<?php

namespace App\Listeners;

use App\Enums\WalletTransactionType;
use App\Events\CreditPaidEvent;
use App\Models\WalletTransaction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AddVendorWalletOnCreditPaid implements ShouldQueue
{
    /**
     * Handle the event.
     */
    public function handle(CreditPaidEvent $event): void
    {
        try {
            DB::beginTransaction();

            $clientCredit = $event->clientCredit;
            $vendor = $clientCredit->vendor;

            // Calculate amount to add to vendor wallet (used_credit - vat_amount)
            $amountToAdd = $clientCredit->used_credit - ($clientCredit->vat_amount ?? 0);

            if ($amountToAdd <= 0) {
                Log::warning('Credit paid but no amount to add to vendor wallet', [
                    'client_credit_id' => $clientCredit->id,
                    'used_credit' => $clientCredit->used_credit,
                    'vat_amount' => $clientCredit->vat_amount,
                ]);
                DB::rollBack();
                return;
            }

            // Get or create vendor wallet
            $wallet = $vendor->wallet;
            if (!$wallet) {
                $wallet = $vendor->wallet()->create([
                    'balance' => 0,
                ]);
            }

            // Update wallet balance
            $previousBalance = $wallet->balance;
            $wallet->balance += $amountToAdd;
            $wallet->save();

            // Create wallet transaction
            WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $vendor->id,
                'type' => WalletTransactionType::CREDIT_PAYMENT,
                'amount' => $amountToAdd,
                'balance_before' => $previousBalance,
                'balance_after' => $wallet->balance,
                'status' => 'completed',
                'note' => "Payment received for client credit #{$clientCredit->id}",
                'modelable_type' => get_class($clientCredit),
                'modelable_id' => $clientCredit->id,
            ]);

            DB::commit();

            Log::info('Vendor wallet updated after credit payment', [
                'client_credit_id' => $clientCredit->id,
                'vendor_id' => $vendor->id,
                'amount_added' => $amountToAdd,
                'new_balance' => $wallet->balance,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to add amount to vendor wallet after credit payment', [
                'client_credit_id' => $event->clientCredit->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}
