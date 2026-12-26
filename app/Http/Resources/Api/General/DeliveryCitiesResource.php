<?php

namespace App\Http\Resources\Api\General;

use Illuminate\Http\Resources\Json\JsonResource;

class DeliveryCitiesResource extends JsonResource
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
            'city_id'        => $this->city_id,
            'city_name'      => $this->city?->name,
            'country_id'     => $this->country_id,
            'country_name'   => $this->country?->name,
            'delivery_price' => (float) $this->delivery_price,
        ];
    }
}
