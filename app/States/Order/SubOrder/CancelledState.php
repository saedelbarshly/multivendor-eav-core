<?php

namespace App\States\Order\SubOrder;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Services\General\DeferredPaymentService;
use App\Services\General\PaymentService;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\States\Order\SubOrder\Contracts\OrderState;

class CancelledState extends OrderState
{
    public function handle(): Order
    {
        $supervisors    = supervisors();
        $client         = $this->client();
        $payment        = $this->payment();
        if ($this->order->orderGroup->status != OrderStatus::CANCELLED) {
            if ($payment) {
                $payment->update([
                    'total'             => $payment->total - $this->order->total,
                    'subtotal'          => $payment->subtotal - $this->order->sub_total,
                    'vat_amount'        => $payment->vat_amount - $this->order->vat,
                    'commission_amount' => $payment->commission_amount - $this->order->commission,
                    'vendor_gross'      => $payment->vendor_gross - $this->order->sub_total,
                    'vendor_payout'     => $payment->vendor_payout - $this->order->vendor_payout,
                    'discount'          => $payment->discount - $this->order->discount,
                    'shipping_cost'     => $payment->shipping_cost - $this->order->shipping_cost,
                ]);

                // The client of a deferred order paid only its shipping
                $isDeferred = $payment->payment_method === PaymentMethod::DEFERRED;
                app(PaymentService::class)->refund($payment, $isDeferred ? $this->order->shipping_cost : $this->order->total, $this->order);

                if ($isDeferred) {
                    app(DeferredPaymentService::class)->reverseDeferredPayment($this->order->orderGroup, $this->order->vendor_id);
                }
            }

            notifySafely($supervisors, new GeneralNotification(NotificationMessages::adminCancelSubOrder($this->order)));
        } else {
            notifySafely($supervisors, new GeneralNotification(NotificationMessages::vendorCancelSubOrder($this->order)));
        }

        $this->returnStock();

        $activeSiblingCount = $this->order->orderGroup->orders()
            ->where('id', '!=', $this->order->id)
            ->whereNot('status', OrderStatus::CANCELLED)
            ->count();

        if ($activeSiblingCount === 0) {
            $this->order->orderGroup->cancel($this->order->cancel_reason);
        }else{
            notifySafely($client, new GeneralNotification(NotificationMessages::clientCancelSubOrder($this->order)));
        }
        return $this->order;
    }
}
