<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Order;

use App\Http\Resources\Api\Dashboard\Admin\User\UserNamesResource;
use App\Http\Resources\Api\Dashboard\Admin\Order\BuyerResource;
use Illuminate\Http\Resources\Json\JsonResource;

class ReturnRequestResource extends JsonResource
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
            'id'            => $this->id,
            'buyer'         => BuyerResource::make($this->buyer_details),
            'seller'        => UserNamesResource::make($this->seller_details),
            'status'        => $this->status,
            'refund_amount' => (float) $this->refund_amount,
            'vat_amount'    => (float) $this->vat_amount,
            'amount_deducted'   => round($this->refund_amount - $this->vat_amount, 2),
            'created_at'    => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'item'          => $this->when($this->relationLoaded('returnItems'), ProductResource::collection($this->returnItems)),

        ];
    }
}
