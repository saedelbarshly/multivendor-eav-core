<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Payment;

use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id'                => $this->id,
            'payment_status'    => $this->payment_status,
            'payment_method'    => $this->payment_method,
            'payable_id'        => $this->payable_id,
            'payable_type'      => class_basename($this->payable_type),
            'paid_amount'       => round($this->paid_amount, 2),
            'total'             => round($this->total, 2),
            'vendor_gross'      => round($this->vendor_gross, 2),
            'vendor_payout'     => round($this->vendor_payout, 2),
            'vat'               => round($this->vat_amount, 2),
            'commission'        => round($this->commission_amount, 2),
            'discount'          => round($this->discount, 2),
            'discount_paid_by'  => $this->discount_paid_by,
            'shipping_cost'     => round($this->shipping_cost, 2),
            'refund_amount'     => round($this->refund_amount, 2),
            'created_at'        => $this->created_at?->format('Y-m-d H:i a'),
        ];
    }
}
