<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Order;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\Dashboard\Supplier\Order\ReturnOrderItemResource;

class ReturnOrderResource extends JsonResource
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
            'is_returnable'     => $this->isReturnable(),
            'order_number'      => $this->order?->uuid,
            'created_at'        => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'client'             => new BuyerResource($this->buyer),
            'return_status'     => $this->status,
            'order_status'      => $this->order?->status,
            'payment_method'    => $this->order?->transaction?->payment_method,
            'refund_amount'     => round($this->refund_amount, 2),
            'vat_amount'        => round($this->vat_amount, 2),
            'amount_deducted'   => round($this->refund_amount - $this->vat_amount, 2),
            'items'             => $this->when($this->relationLoaded('returnItems'), ReturnOrderItemResource::collection($this->returnItems))
        ];
    }
}
