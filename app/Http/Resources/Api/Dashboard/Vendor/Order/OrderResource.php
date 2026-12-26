<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Order;

use App\Models\Rate;
use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\Dashboard\Vendor\Order\ItemResource;
use App\Http\Resources\Api\Dashboard\Vendor\Rate\RatingResource;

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
        $payment = $this->orderGroup->payment;
        $discountPaidByVendor = $payment?->discount_paid_by === 'vendor';

        return [
            'id'                    => $this->id,
            'number'                => $this->number,
            'status'                => $this->status,
            'created_at'            => $this->when(!is_null($this->created_at), $this->created_at?->translatedFormat('l j F Y, h:iA')),
            'status_times'          => $this->formattedStatusTimes,
            'cancel_by'             => $this->cancel_by,
            'cancel_reason'         => $this->cancel_reason,
            'delivery_method'   => $this->orderGroup->delivery_method,
            'delivery_method_translation'   => $this->orderGroup->delivery_method->getLabel(),
            'invoice'               => [
                'subtotal'              => round($this->sub_total, 2),
                'discount' => [
                    'amount'            => round($this->discount, 2),
                    'paid_by'           => $payment?->discount_paid_by ?? 'platform',
                    'affects_you'       => $discountPaidByVendor,
                ],
                'shipping_cost'         => round($this->shipping_cost, 2),
                'vat'                   => round($this->vat, 2),
                'gross_amount'          => round($this->sub_total - ($discountPaidByVendor ? $this->discount : 0) + $this->shipping_cost + $this->vat, 2),
                'platform_commission'   => $this->calculateCommission(),
                'platform_commission_percentage'   => $this->getCommissionPercentage(),
                'net_payout'            => $this->calculateNetPayout($discountPaidByVendor),
            ],

            'payment' => [
                'status'                => $payment?->payment_status,
                'method'                => $payment?->payment_method,
            ],

            // Deferred payment breakdown (if applicable)
            'deferred_amount' => $this->when(
                $payment?->deferred_invoice_id,
                function () use ($payment) {
                    // Get the deferred amount from credit transaction for this order
                    $transaction = \App\Models\CreditTransaction::where('transactionable_type', \App\Models\OrderGroup::class)
                        ->where('transactionable_id', $this->orderGroup->id)
                        ->first();
                    
                    return $transaction ? round($transaction->amount, 2) : 0;
                }
            ),
            'online_paid_amount' => $this->when(
                $payment?->deferred_invoice_id,
                function () use ($payment) {
                    // Get the deferred amount from credit transaction
                    $transaction = \App\Models\CreditTransaction::where('transactionable_type', \App\Models\OrderGroup::class)
                        ->where('transactionable_id', $this->orderGroup->id)
                        ->first();
                    
                    $deferredAmount = $transaction ? $transaction->amount : 0;
                    return round(($payment?->total ?? 0) - $deferredAmount, 2);
                }
            ),

            'phone_code'                => $this->orderGroup->phone_code,
            'phone'                     => $this->orderGroup->phone,
            'client'                    => new ClientResource($this->orderGroup->resolved_client),
            'location'                  => new LocationResource($this->resolved_location),
            'vendor_rate'               => $this->vendorRate() ? new RatingResource($this->vendorRate()) : null,
            'items'                     => ItemResource::collection($this->items->load('product', 'variant', 'offer')),
        ];
    }

    private function vendorRate()
    {
        return Rate::where('rateable_id', $this->id)
            ->where('rateable_type', User::class)
            ->where('order_id', $this->order_id)->first();
    }

    /**
     * Calculate commission based on vendor's billing type
     * Returns 0 for SUBSCRIPTION vendors, actual commission for COMMISSION vendors
     */
    private function calculateCommission(): float
    {
        // Load vendor with merchant relationship
        $vendor = $this->vendor;
        $vendor?->loadMissing('merchant');
        
        // Check vendor's billing type
        $billingType = $vendor?->merchant?->billing_type;
        
        // Only charge commission if billing type is COMMISSION
        if ($billingType === \App\Enums\BillingType::COMMISSION) {
            return round($this->commission, 2);
        }
        
        return 0;
    }

    /**
     * Get commission percentage based on vendor's billing type
     */
    private function getCommissionPercentage(): float
    {
        // Load vendor with merchant relationship
        $vendor = $this->vendor;
        $vendor?->loadMissing('merchant');
        
        // Check vendor's billing type
        $billingType = $vendor?->merchant?->billing_type;
        
        // Only show commission percentage if billing type is COMMISSION
        if ($billingType === \App\Enums\BillingType::COMMISSION) {
            return round($this->commission_percentage, 2);
        }
        
        return 0;
    }

    /**
     * Calculate net payout based on vendor's billing type
     */
    private function calculateNetPayout(bool $discountPaidByVendor): float
    {
        // Load vendor with merchant relationship
        $vendor = $this->vendor;
        $vendor?->loadMissing('merchant');
        
        // Check vendor's billing type
        $billingType = $vendor?->merchant?->billing_type;
        
        // Calculate base amount (subtotal - vendor-paid discount + shipping + vat)
        $baseAmount = $this->sub_total - ($discountPaidByVendor ? $this->discount : 0) + $this->shipping_cost + $this->vat;
        
        // Deduct commission only if billing type is COMMISSION
        if ($billingType === \App\Enums\BillingType::COMMISSION) {
            return round($baseAmount - $this->commission, 2);
        }
        
        // For SUBSCRIPTION vendors, they get the full amount (no commission deducted)
        return round($baseAmount, 2);
    }
}
