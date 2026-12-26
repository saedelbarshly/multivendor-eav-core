<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Order;

use App\Models\Country;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\Country\CountryResource;
use App\Http\Resources\Api\Website\Location\LocationResource;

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
            'email'         => $this->email,
            'phone_code'    => $this->phone_code,
            'phone'         => $this->phone,
            'avatar'        => $this->avatar,
        ];
    }
}
