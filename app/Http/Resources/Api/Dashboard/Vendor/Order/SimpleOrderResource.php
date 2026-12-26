<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Order;

use GuzzleHttp\Client;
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
        return [
            'id'             => $this->id,
            'number'         => $this->number,
            'status'         => $this->status,
            'media'          => $this->media,
            'client'         => new ClientResource($this->orderGroup->resolved_client),
            'delivery_method'   => $this->orderGroup->delivery_method,
            'delivery_method_translation'   => $this->orderGroup->delivery_method->getLabel(),
            'item'           => $this->items->count(),
            'vendor_payout'  => $this->vendor_payout,
            'created_at'     => $this->created_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
