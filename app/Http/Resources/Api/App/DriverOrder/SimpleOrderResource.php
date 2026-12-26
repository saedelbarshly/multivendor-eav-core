<?php

namespace App\Http\Resources\Api\App\DriverOrder;

use App\Http\Resources\Api\General\ClientResource;
use Illuminate\Http\Resources\Json\JsonResource;

class SimpleOrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $payment = $this->payment;
        
        return [
            'id'                => $this->id,
            'number'            => $this->number,
            'client'            => ClientResource::make($this->client),
            'item'              => $this->orderItems->count(),
            'status'            => $this->status,
            'status_translated' => $this->status->getLabel(),
            'shipping_cost'     => round($payment?->shipping_cost ?? 0, 2),
            'total'             => round($payment?->total ?? 0, 2),
            'order_at'          => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'last_status_time'  => $this->updated_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
