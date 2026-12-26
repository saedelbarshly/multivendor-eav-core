<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Home;

use Illuminate\Http\Resources\Json\JsonResource;

class ClientResource extends JsonResource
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
            'name'          => $this->name,
            'avatar'        => $this->avatar,
            'total_orders'  => (int) $this->total_orders,
        ];
    }
}
