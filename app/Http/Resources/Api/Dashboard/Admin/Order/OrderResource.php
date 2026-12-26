<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Order;

use App\Http\Resources\Api\Dashboard\Admin\Chat\MessageResource;
use App\Http\Resources\Api\General\DriverResource;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        // Access payment data
        $payment = $this->payment;
        $discountPaidByPlatform = $payment?->discount_paid_by === 'platform';

        return [
            'id'           => $this->id,
            'number'       => $this->number,
            'status'       => $this->status,
            'created_at'   => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'status_times' => $this->formattedStatusTimes,
            'cancel_reason'=> $this->cancel_reason,
            'client'       => ClientResource::make($this->resolved_client),
            'driver'       => DriverResource::make($this->resolved_driver),
            'chat'         => MessageResource::collection($this->messages),
            'phone_code'   => $this->phone_code,
            'phone'        => $this->phone,
            'location'     => LocationResource::make($this->resolved_location),
            'delivery_method'   => $this->delivery_method,
            'delivery_method_translation'   => $this->delivery_method->getLabel(),
            'sub_orders'   => SubOrderResource::collection($this->orders),

            // Customer payment breakdown
            'customer' => [
                'subtotal'      => round($payment->subtotal, 2),
                'discount'      => round($payment->discount, 2),
                'shipping_cost' => round($payment->shipping_cost, 2),
                'vat'           => round($payment->vat_amount, 2),
                'total'         => round($payment->total, 2),
                'paid_amount'   => round($payment->paid_amount, 2),
                'refund_amount' => round($payment->refund_amount, 2),
            ],

            // Discount information
            'discount' => $this->when(
                $payment->discount > 0,
                [
                    'amount'   => round($payment->discount, 2),
                    'paid_by'  => $payment->discount_paid_by, // vendor | platform
                    'affects_platform' => $discountPaidByPlatform,
                ]
            ),

            // Platform financials (calculated from sub-orders based on vendor billing types)
            'platform' => [
                'commission_percentage' => round($payment->commission_percentage, 2),
                'commission_amount'    => $this->calculatePlatformCommission(),
                'discount_cost' => $discountPaidByPlatform ? round($payment->discount, 2) : 0,
                'net_profit'    => round(
                    $this->calculatePlatformCommission() - ($discountPaidByPlatform ? $payment->discount : 0),
                    2
                ),
            ],

            // Vendor payout summary
            'vendors' => [
                'gross_amount'  => round($payment->vendor_gross, 2),
                'commission'    => $this->calculatePlatformCommission(),
                'net_payout'    => round($payment->vendor_payout, 2),
            ],

            // Payment information
            'payment' => [
                'status' => $payment->payment_status,
                'method' => $payment->payment_method,
            ],

            // Deferred payment breakdown (if applicable)
            'deferred_amount' => $this->when(
                $payment->deferred_invoice_id,
                function () use ($payment) {
                    // Get the deferred amount from credit transaction for this order group
                    $transaction = \App\Models\CreditTransaction::where('transactionable_type', \App\Models\OrderGroup::class)
                        ->where('transactionable_id', $this->id)
                        ->first();
                    
                    return $transaction ? round($transaction->amount, 2) : 0;
                }
            ),
            'online_paid_amount' => $this->when(
                $payment->deferred_invoice_id,
                function () use ($payment) {
                    // Get the deferred amount from credit transaction
                    $transaction = \App\Models\CreditTransaction::where('transactionable_type', \App\Models\OrderGroup::class)
                        ->where('transactionable_id', $this->id)
                        ->first();
                    
                    $deferredAmount = $transaction ? $transaction->amount : 0;
                    return round($payment->total - $deferredAmount, 2);
                }
            ),

            // Refund summary (if applicable)
            'refund' => $this->when(
                $payment->refund_amount > 0,
                [
                    'amount'     => round($payment->refund_amount, 2),
                    'handled_at' => $payment->updated_at?->translatedFormat('l j F Y, h:iA'),
                ]
            ),
        ];
    }

    /**
     * Calculate platform commission based on vendor billing types
     * Only vendors with COMMISSION billing type contribute to platform commission
     */
    private function calculatePlatformCommission(): float
    {
        $totalCommission = 0;

        // Loop through all sub-orders and sum commission only for COMMISSION billing type vendors
        foreach ($this->orders as $order) {
            // Load vendor with merchant relationship
            $vendor = $order->vendor;
            $vendor?->loadMissing('merchant');
            
            // Check if vendor has COMMISSION billing type
            $billingType = $vendor?->merchant?->billing_type;
            
            if ($billingType === \App\Enums\BillingType::COMMISSION) {
                $totalCommission += $order->commission;
            }
        }

        return round($totalCommission, 2);
    }
}
