<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Order;

use Illuminate\Http\Resources\Json\JsonResource;

class BuyerOrderResource extends JsonResource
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
            'id'             => $this->id,
            'uuid'           => $this->uuid,
            'products'       => $this->items_images,
            'price'          => (float) $this->transaction->total,
            'status'         => $this->status,
            'payment_method' => $this->transaction->payment_method,
            'payment_status' => $this->transaction->payment_status,
            'created_at'     => $this->created_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
