<?php

namespace App\States\Order\SubOrder;

use App\Enums\DeliveryMethod;
use App\Enums\OrderStatus;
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
        if ($this->vendorTookTheCash()) {
            $this->settleCash();
        } elseif (!$isDeferred) {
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

    /** A pickup order paid in cash is paid at the vendor's store */
    private function vendorTookTheCash(): bool
    {
        $orderGroup = $this->order->orderGroup;

        return $orderGroup->payment?->payment_method === PaymentMethod::COD
            && $orderGroup->delivery_method === DeliveryMethod::RECEIVE
            && !$orderGroup->driver_id
            && $orderGroup->status === OrderStatus::COMPLETED; // an admin who closes it as received has the cash
    }

    /**
     * The vendor keeps the cash and gives back what is not theirs, the
     * commission and the vat. The platform adds the coupon discount.
     */
    private function settleCash(): void
    {
        $difference = round($this->order->vendor_payout - $this->order->total, 2);
        $wallet = WalletService::make($this->vendor());

        if ($difference < 0) {
            $wallet->charge(-$difference, WalletTransactionType::CASH_SETTLEMENT, $this->order);
        } elseif ($difference > 0) {
            $wallet->deposit($difference, WalletTransactionType::CASH_SETTLEMENT, modelable: $this->order);
        }
    }
}
