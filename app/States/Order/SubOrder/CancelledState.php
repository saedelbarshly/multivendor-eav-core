<?php

namespace App\States\Order\SubOrder;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Enums\WalletTransactionType;
use App\Services\General\WalletService;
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
        $walletService  = WalletService::make($client);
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
                    'refund_amount'     => $payment->refund_amount + $this->order->total,
                ]);
            }

            $walletService = WalletService::make($client);
            $walletService->deposit(
                amount: $this->order->total,
                type: WalletTransactionType::REFUND,
                status: 'completed',
                reference: null,
                modelable: $this->order
            );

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
