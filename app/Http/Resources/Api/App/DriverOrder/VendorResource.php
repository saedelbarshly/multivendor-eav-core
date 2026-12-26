<?php

namespace App\Http\Resources\Api\App\DriverOrder;

use Illuminate\Http\Resources\Json\JsonResource;

class VendorResource extends JsonResource
{
    public $order_id = null;

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id'           => $this->id,
            'name'         => $this->profile?->name,
            'logo'         => $this->profile?->logo,
            'is_rated'     => $this->order_id ? (bool) $this->isRated($this->order_id) : false,
        ];
    }

    private function isRated($orderId)
    {
        return $this->ratings()->where('order_id', $orderId)->exists();
    }
}
