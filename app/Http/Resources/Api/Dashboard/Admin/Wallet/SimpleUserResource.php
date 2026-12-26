<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Wallet;

use Illuminate\Http\Resources\Json\JsonResource;

class SimpleUserResource extends JsonResource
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
            'user_type'     => $this->user_type,
        ];
    }
}
