<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Home;

use Illuminate\Http\Resources\Json\JsonResource;

class DriverResource extends JsonResource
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
            'name'              => $this->name,
            'avatar'            => $this->avatar,
            'phone'             => $this->phone,
            'total_deliveries'  => (int) $this->total_deliveries,
        ];
    }
}
