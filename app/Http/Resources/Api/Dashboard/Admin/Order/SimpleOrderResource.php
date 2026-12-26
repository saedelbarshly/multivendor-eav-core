<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Order;

use App\Enums\OrderStatus;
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
            'id'            => $this->id,
            'number'        => $this->number,
            'media'         => $this->media,
            'delivery_method'   => $this->delivery_method,
            'delivery_method_translation'   => $this->delivery_method->getLabel(),
            'sub_orders'    => $this->orders->count(),
            'items'         => $this->orderItems->count(),
            'status'        => $this->status,
            'client'        => ClientResource::make($this->resolved_client),
            'created_at'    => $this->created_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
