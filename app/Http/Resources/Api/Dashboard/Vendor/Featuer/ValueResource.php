<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Featuer;

use Illuminate\Http\Resources\Json\JsonResource;

class ValueResource extends JsonResource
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
            'id'        => $this->id,
            'value'     => $this->value,
            'hex_color' => $this->when($this->hex_color,$this->hex_color),
        ];
    }
}
