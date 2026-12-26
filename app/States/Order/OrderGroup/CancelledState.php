<?php

namespace App\States\Order\OrderGroup;

use App\Models\Order;
use App\Enums\OrderStatus;
use App\Models\OrderGroup;
use App\Enums\WalletTransactionType;
use App\Services\General\WalletService;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\States\Order\OrderGroup\Contracts\OrderGroupState;

class CancelledState extends OrderGroupState
{
    public function handle(): OrderGroup
    {
        $client         = $this->client();
        $payment        = $this->payment();
        
        // Only refund if there's an amount to refund (not already refunded by sub-orders)
        if ($payment && $payment->total > 0) {
            $walletService  = WalletService::make($client);
            $walletService->deposit(
                amount: $payment->total,
                type: WalletTransactionType::REFUND,
                status: 'completed',
                reference: null,
                modelable: $this->orderGroup,
            );
        }

        $this->orderGroup->orders()->whereNot('status', OrderStatus::CANCELLED)->each(function (Order $order) {
            $order->cancel($this->orderGroup->cancel_reason);

            
        });

        notifySafely($client, new GeneralNotification(NotificationMessages::clientOrderStatus($this->orderGroup)));
        return $this->orderGroup;
    }
}
