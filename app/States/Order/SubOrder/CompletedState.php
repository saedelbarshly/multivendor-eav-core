<?php

namespace App\States\Order\SubOrder;

use App\Enums\PaymentMethod;
use App\Enums\WalletTransactionType;
use App\Models\Order;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\Services\General\WalletService;
use App\States\Order\SubOrder\Contracts\OrderState;

class CompletedState extends OrderState
{
    public function handle(): Order
    {
        $vendor = $this->vendor();
        notifySafely($vendor, new GeneralNotification(NotificationMessages::vendorCompletedOrder($this->order)));
        
        // Check if payment method is deferred
        $payment = $this->order->orderGroup->payment;
        $isDeferred = $payment && $payment->payment_method === PaymentMethod::DEFERRED;
        
        // Only deposit to vendor wallet if payment is NOT deferred
        // For deferred payments, vendor will be paid when client pays the deferred invoice
        if (!$isDeferred) {
            $walletService = WalletService::make($this->vendor());
            $walletService->deposit(
                amount: $this->order->vendor_payout,
                type: WalletTransactionType::DEPOSIT,
                status: 'completed',
                reference: null,
                modelable: $this->order
            );
        }
        
        return $this->order;
    }
}
