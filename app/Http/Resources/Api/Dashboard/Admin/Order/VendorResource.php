<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Order;

use Illuminate\Http\Resources\Json\JsonResource;

class VendorResource extends JsonResource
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
            'store_name'    => $this->profile?->name,
            'logo'          => $this->profile?->logo,
            'phone_code'    => $this->phone_code,
            'phone'         => $this->phone,
            'email'         => $this->email,
        ];
    }
}
