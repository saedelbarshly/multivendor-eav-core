<?php

namespace App\Http\Resources\Api\App\Order;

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
            'id'                => $this->id,
            'number'            => $this->number,
            'media'             => $this->media,
            'item'              => $this->orderItems->count(),
            'status'            => $this->status,
            'status_translated' => $this->status->getLabel(),
            'order_at'          => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'last_status_time'  => $this->updated_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
