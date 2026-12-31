<?php

namespace App\States\Order\OrderGroup;

use App\Models\Order;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\OrderGroup;
use App\Services\General\DeferredPaymentService;
use App\Services\General\PaymentService;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\States\Order\OrderGroup\Contracts\OrderGroupState;

class CancelledState extends OrderGroupState
{
    public function handle(): OrderGroup
    {
        $client         = $this->client();
        $payment        = $this->payment();
        
        // The total is what the sub-orders cancelled before did not take off
        if ($payment) {
            // The client of a deferred order paid only its shipping
            $isDeferred = $payment->payment_method === PaymentMethod::DEFERRED;
            app(PaymentService::class)->refund($payment, $isDeferred ? $payment->shipping_cost : $payment->total, $this->orderGroup);

            if ($isDeferred) {
                app(DeferredPaymentService::class)->reverseDeferredPayment($this->orderGroup);
            }
        }

        $this->orderGroup->orders()->whereNot('status', OrderStatus::CANCELLED)->each(function (Order $order) {
            $order->cancel($this->orderGroup->cancel_reason);

            
        });

        notifySafely($client, new GeneralNotification(NotificationMessages::clientOrderStatus($this->orderGroup)));
        return $this->orderGroup;
    }
}
