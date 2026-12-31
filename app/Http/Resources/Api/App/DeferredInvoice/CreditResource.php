<?php

namespace App\Http\Resources\Api\App\DeferredInvoice;

use App\Http\Resources\Api\General\VendorResource;
use Illuminate\Http\Resources\Json\JsonResource;

class CreditResource extends JsonResource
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
            'id' => $this->id,
            'vendor' => VendorResource::make($this->vendor),
            'credit_limit' => round($this->credit_limit,2),
            'used_credit' => round($this->used_credit,2),
            'available_credit' => $this->available_credit,
            // The completed orders, which can be repaid now
            'payable_amount' => $this->payableAmount(),
            'is_active' => $this->is_active,
            'paid_at' => $this->paid_at?->format('Y-m-d'),
            'notes' => $this->notes,
            'status' => $this->status->value,
            'status_translation' => $this->status->getLabel(),
            'is_expired' => $this->isExpired(),
            'created_at' => $this->created_at?->format('Y-m-d'),
            'expires_at' => $this->expires_at?->format('Y-m-d'),
        ];
    }
}
